<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_role_can_open_the_dashboard(): void
    {
        foreach ([$this->admin(), $this->operator(), $this->customer()] as $user) {
            $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('Dasbor');
        }
    }

    public function test_dashboard_numbers_come_from_the_database(): void
    {
        $admin = $this->admin();
        $svc = app(DashboardService::class);

        $this->assertSame(0, $svc->summary($admin)['total_shipments']);

        $this->shipment(null, null, ['current_status' => ShipmentStatus::InTransit]);
        $this->shipment(null, null, ['current_status' => ShipmentStatus::InTransit, 'estimated_arrival_at' => now()->addDays(23)]); // delayed
        $this->shipment(null, null, ['current_status' => ShipmentStatus::Delivered, 'delivered_at' => now()]);
        $this->shipment(null, null, ['current_status' => ShipmentStatus::Cancelled]);

        $s = $svc->summary($admin);
        $this->assertSame(3, $s['total_shipments'], 'cancelled shipments are not counted');
        $this->assertSame(2, $s['in_transit']);
        $this->assertSame(1, $s['delivered']);
        $this->assertSame(1, $s['delayed']);
        $this->assertSame(33.3, $s['delay_rate']);
        $this->assertSame(1, $s['by_status']['CANCELLED']);
    }

    public function test_open_exceptions_and_exception_rate(): void
    {
        $op = $this->operator();
        $a = $this->shipment(null, $op, ['current_status' => ShipmentStatus::InTransit]);
        $b = $this->shipment(null, $op, ['current_status' => ShipmentStatus::InTransit]);
        $a->exceptions()->create(['type' => 'CUSTOMS_HOLD', 'severity' => 'HIGH', 'status' => 'OPEN', 'description' => 'x', 'detected_at' => now(), 'reported_by' => $op->id]);
        $a->exceptions()->create(['type' => 'DAMAGED', 'severity' => 'LOW', 'status' => 'INVESTIGATING', 'description' => 'y', 'detected_at' => now(), 'reported_by' => $op->id]);
        $b->exceptions()->create(['type' => 'WEATHER_DELAY', 'severity' => 'LOW', 'status' => 'RESOLVED', 'description' => 'z', 'detected_at' => now()->subHours(5), 'resolved_at' => now(), 'reported_by' => $op->id]);

        $s = app(DashboardService::class)->summary($this->admin());

        $this->assertSame(2, $s['open_exceptions']);
        $this->assertSame(100.0, $s['exception_rate']);
        $this->assertSame(5.0, $s['kpi']['exception_resolution_hours']);
    }

    public function test_kpis(): void
    {
        $now = now();
        $this->shipment(null, null, ['current_status' => ShipmentStatus::Delivered, 'expected_arrival_at' => $now->copy()->subDays(2), 'estimated_arrival_at' => $now->copy()->subDays(2), 'delivered_at' => $now->copy()->subDays(3)]); // on time
        $this->shipment(null, null, ['current_status' => ShipmentStatus::Delivered, 'expected_arrival_at' => $now->copy()->subDays(5), 'estimated_arrival_at' => $now->copy()->subDays(5), 'delivered_at' => $now->copy()->subDays(5)->addHours(10)]); // 10 h late
        $this->shipment(null, null, ['current_status' => ShipmentStatus::Delivered, 'expected_arrival_at' => $now->copy()->subDays(8), 'estimated_arrival_at' => $now->copy()->subDays(8), 'delivered_at' => $now->copy()->subDays(8)->addHours(20)]); // 20 h late
        $this->shipment(null, null, ['current_status' => ShipmentStatus::Delivered, 'expected_arrival_at' => $now->copy()->subDays(9), 'estimated_arrival_at' => $now->copy()->subDays(9), 'delivered_at' => $now->copy()->subDays(10)]); // on time

        $kpi = app(DashboardService::class)->kpi($this->admin());

        $this->assertSame(50.0, $kpi['on_time_delivery_rate']);
        $this->assertSame(15.0, $kpi['average_delay_hours']);
    }

    public function test_kpis_are_null_without_data(): void
    {
        $kpi = app(DashboardService::class)->kpi($this->admin());

        $this->assertNull($kpi['on_time_delivery_rate']);
        $this->assertNull($kpi['average_delay_hours']);
        $this->assertNull($kpi['exception_resolution_hours']);
    }

    public function test_customer_dashboard_only_counts_own_shipments(): void
    {
        $me = $this->customer();
        $this->shipment($me, null, ['current_status' => ShipmentStatus::InTransit]);
        $this->shipment(null, null, ['current_status' => ShipmentStatus::InTransit]);
        $this->shipment(null, null, ['current_status' => ShipmentStatus::InTransit]);

        $this->assertSame(1, app(DashboardService::class)->summary($me)['total_shipments']);
        $this->assertSame(3, app(DashboardService::class)->summary($this->admin())['total_shipments']);
        $this->actingAs($me)->getJson('/dashboard/data')->assertOk()->assertJsonPath('total_shipments', 1);
    }

    public function test_shipments_by_carrier(): void
    {
        $a = \App\Models\Carrier::factory()->create(['name' => 'Alpha Lines']);
        $b = \App\Models\Carrier::factory()->create(['name' => 'Beta Lines']);
        \App\Models\Carrier::factory()->create(['name' => 'Unused Lines']);
        $this->shipment(null, null, ['carrier_id' => $a->id]);
        $this->shipment(null, null, ['carrier_id' => $a->id]);
        $this->shipment(null, null, ['carrier_id' => $b->id]);

        $by = app(DashboardService::class)->summary($this->admin())['by_carrier'];

        $this->assertSame(['Alpha Lines' => 2, 'Beta Lines' => 1], $by);
    }

    public function test_dashboard_shows_the_group_scenario_to_staff(): void
    {
        config(['cargotrace.group.name' => 'Group Z', 'cargotrace.group.route' => 'Test → Route']);

        $this->actingAs($this->operator())->get('/dashboard')->assertSee('Group Z')->assertSee('Test → Route');
    }

    public function test_dashboard_map_lists_only_visible_in_transit_shipments(): void
    {
        $me = $this->customer();
        $mine = $this->shipment($me, null, ['current_status' => ShipmentStatus::InTransit]);
        $other = $this->shipment(null, null, ['current_status' => ShipmentStatus::InTransit]);
        $this->shipment($me, null, ['current_status' => ShipmentStatus::Booked]);

        $mine_json = $this->actingAs($me)->getJson('/dashboard/map')->assertOk()->json('points');
        $this->assertCount(1, $mine_json);
        $this->assertSame($mine->shipment_number, $mine_json[0]['number']);
        $this->assertArrayHasKey('lat', $mine_json[0]['origin']);
        $this->assertArrayHasKey('lng', $mine_json[0]['destination']);
        $this->assertNotEmpty($mine_json[0]['carrier']);

        $this->assertCount(2, $this->actingAs($this->admin())->getJson('/dashboard/map')->json('points'));
        $this->assertNotContains($other->shipment_number, array_column($mine_json, 'number'));
    }
}
