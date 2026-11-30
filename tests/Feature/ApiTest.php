<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_create_a_shipment_through_the_api(): void
    {
        Sanctum::actingAs($op = $this->operator());

        $res = $this->postJson('/api/shipments', $this->shipmentPayload())->assertCreated();

        $res->assertJsonPath('data.status', 'CREATED')
            ->assertJsonStructure(['data' => ['id', 'shipment_number', 'carrier', 'origin', 'destination', 'items', 'delay' => ['is_delayed', 'severity', 'reason']]]);
        $this->assertDatabaseHas('shipments', ['created_by' => $op->id]);
    }

    public function test_validation_errors_use_the_consistent_422_format(): void
    {
        Sanctum::actingAs($this->operator());

        $this->postJson('/api/shipments', [])->assertStatus(422)
            ->assertJson(['success' => false, 'message' => 'The given data was invalid.'])
            ->assertJsonValidationErrors(['customer_id', 'carrier_id', 'origin_id', 'destination_id', 'cargo_type', 'weight_kg', 'items']);
    }

    public function test_customer_cannot_create_update_or_delete(): void
    {
        $customer = $this->customer();
        $s = $this->shipment($customer);
        Sanctum::actingAs($customer);

        $this->postJson('/api/shipments', $this->shipmentPayload())->assertForbidden()->assertJson(['success' => false]);
        $this->patchJson("/api/shipments/{$s->id}", ['cargo_type' => 'X'])->assertForbidden();
        $this->deleteJson("/api/shipments/{$s->id}")->assertForbidden();
    }

    public function test_customer_list_and_detail_are_scoped_to_own_shipments(): void
    {
        $me = $this->customer();
        $mine = $this->shipment($me);
        $this->shipment();           // someone else's
        $this->shipment();

        Sanctum::actingAs($me);
        $this->getJson('/api/shipments')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->getJson('/api/shipments/'.$mine->id)->assertOk();
        $this->getJson('/api/shipments/'.($mine->id + 1))->assertForbidden();
    }

    public function test_missing_resources_return_404_json(): void
    {
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/shipments/424242')->assertNotFound()->assertJson(['success' => false]);
        $this->getJson('/api/does-not-exist')->assertNotFound()->assertJson(['success' => false]);
    }

    public function test_show_returns_items_and_delay_explanation(): void
    {
        Sanctum::actingAs($this->admin());
        $s = $this->shipment(null, null, ['current_status' => ShipmentStatus::InTransit]);
        $s->items()->create(['description' => 'Boxes', 'quantity' => 3]);

        $this->getJson("/api/shipments/{$s->id}")->assertOk()
            ->assertJsonPath('data.items.0.description', 'Boxes')
            ->assertJsonPath('data.delay.is_delayed', false)
            ->assertJsonPath('data.delay.values.high_threshold_hours', 12);
    }

    public function test_partial_update_with_patch(): void
    {
        Sanctum::actingAs($op = $this->operator());
        $s = $this->shipment(null, $op);

        $this->patchJson("/api/shipments/{$s->id}", ['cargo_type' => 'Coffee beans'])->assertOk()->assertJsonPath('data.cargo_type', 'Coffee beans');
        $this->putJson("/api/shipments/{$s->id}", ['weight_kg' => -5])->assertStatus(422);
    }

    public function test_delete_rules_through_the_api(): void
    {
        Sanctum::actingAs($this->admin());
        $fresh = $this->shipment();
        $moving = $this->shipment(null, null, ['current_status' => ShipmentStatus::InTransit]);

        $this->deleteJson("/api/shipments/{$moving->id}")->assertStatus(422);
        $this->deleteJson("/api/shipments/{$fresh->id}")->assertOk()->assertJson(['success' => true]);
        $this->getJson("/api/shipments/{$fresh->id}")->assertNotFound();
    }

    // ---- search / filter / sort / pagination (server side) -----------------

    public function test_list_is_paginated_on_the_server(): void
    {
        Sanctum::actingAs($this->admin());
        \App\Models\Shipment::factory()->count(7)->create();

        $this->getJson('/api/shipments?per_page=3')->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total', 7)->assertJsonPath('meta.last_page', 3)->assertJsonPath('meta.per_page', 3);
        $this->getJson('/api/shipments?per_page=3&page=3')->assertJsonCount(1, 'data');
        $this->getJson('/api/shipments?per_page=500')->assertStatus(422); // max 100
    }

    public function test_search_by_shipment_number(): void
    {
        Sanctum::actingAs($this->admin());
        $a = $this->shipment(null, null, ['shipment_number' => 'CT-AAA-0001']);
        $this->shipment(null, null, ['shipment_number' => 'CT-BBB-0002']);

        $this->getJson('/api/shipments?q=AAA')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a->id);
        $this->getJson('/api/shipments?q=CT-')->assertJsonCount(2, 'data');
        $this->getJson('/api/shipments?q=%25')->assertJsonCount(0, 'data'); // % is escaped, not a wildcard
    }

    public function test_filter_by_status_carrier_origin_destination(): void
    {
        Sanctum::actingAs($this->admin());
        $a = $this->shipment(null, null, ['current_status' => ShipmentStatus::InTransit]);
        $this->shipment(null, null, ['current_status' => ShipmentStatus::Booked]);

        $this->getJson('/api/shipments?status=IN_TRANSIT')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a->id);
        $this->getJson("/api/shipments?carrier_id={$a->carrier_id}")->assertJsonCount(1, 'data');
        $this->getJson("/api/shipments?origin_id={$a->origin_id}&destination_id={$a->destination_id}")->assertJsonCount(1, 'data');
        $this->getJson('/api/shipments?status=NOT_A_STATUS')->assertStatus(422);
    }

    public function test_filter_by_date_range(): void
    {
        Sanctum::actingAs($this->admin());
        $early = $this->shipment(null, null, ['expected_departure_at' => '2026-03-10 08:00:00', 'expected_arrival_at' => '2026-04-10 08:00:00', 'estimated_arrival_at' => '2026-04-10 08:00:00']);
        $this->shipment(null, null, ['expected_departure_at' => '2026-08-10 08:00:00', 'expected_arrival_at' => '2026-09-10 08:00:00', 'estimated_arrival_at' => '2026-09-10 08:00:00']);

        $this->getJson('/api/shipments?date_from=2026-03-01&date_to=2026-03-31')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $early->id);
        $this->getJson('/api/shipments?date_from=2026-03-31&date_to=2026-03-01')->assertStatus(422);
    }

    public function test_filter_by_delay_status(): void
    {
        Sanctum::actingAs($this->admin());
        $late = $this->shipment(null, null, ['current_status' => ShipmentStatus::InTransit, 'estimated_arrival_at' => now()->addDays(22)]); // ETA > expected (+20 d)
        $ok = $this->shipment(null, null, ['current_status' => ShipmentStatus::InTransit]);
        $overdue = $this->shipment(null, null, [
            'current_status' => ShipmentStatus::InTransit,
            'expected_departure_at' => now()->subDays(30), 'expected_arrival_at' => now()->subDay(), 'estimated_arrival_at' => now()->subDay(),
        ]);

        $delayed = collect($this->getJson('/api/shipments?delay=delayed')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$late->id, $overdue->id], $delayed);

        $this->getJson('/api/shipments?delay=on_time')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ok->id);
    }

    public function test_sorting_is_whitelisted(): void
    {
        Sanctum::actingAs($this->admin());
        $a = $this->shipment(null, null, ['shipment_number' => 'CT-001']);
        $b = $this->shipment(null, null, ['shipment_number' => 'CT-002']);

        $this->getJson('/api/shipments?sort=shipment_number&direction=asc')->assertJsonPath('data.0.id', $a->id);
        $this->getJson('/api/shipments?sort=shipment_number&direction=desc')->assertJsonPath('data.0.id', $b->id);
        $this->getJson('/api/shipments?sort=password;drop')->assertStatus(422);
    }

    public function test_web_list_supports_search_filter_and_pagination(): void
    {
        $admin = $this->admin();
        \App\Models\Shipment::factory()->count(12)->create();
        $needle = $this->shipment(null, null, ['shipment_number' => 'CT-NEEDLE-1', 'current_status' => ShipmentStatus::Booked]);

        $this->actingAs($admin)->get('/shipments')->assertOk()->assertSee('page=2', false);
        $this->actingAs($admin)->get('/shipments?q=NEEDLE')->assertOk()->assertSee('CT-NEEDLE-1');
        $this->actingAs($admin)->get('/shipments?status=BOOKED')->assertOk()->assertSee('CT-NEEDLE-1');
        $this->actingAs($admin)->get('/shipments?sort=bad')->assertSessionHasErrors('sort');
    }

    public function test_dashboard_endpoint_returns_database_numbers(): void
    {
        Sanctum::actingAs($this->admin());
        $this->shipment(null, null, ['current_status' => ShipmentStatus::InTransit]);
        $this->shipment(null, null, ['current_status' => ShipmentStatus::Delivered, 'delivered_at' => now()]);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.total_shipments', 2)
            ->assertJsonPath('data.in_transit', 1)
            ->assertJsonPath('data.delivered', 1)
            ->assertJsonPath('data.by_status.IN_TRANSIT', 1);
    }

    public function test_api_rate_limits_login_attempts(): void
    {
        $this->customer(['email' => 'rl@test.com']);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/login', ['email' => 'rl@test.com', 'password' => 'bad'])->assertStatus(401);
        }
        $this->postJson('/api/login', ['email' => 'rl@test.com', 'password' => 'bad'])->assertStatus(429)->assertJson(['success' => false]);
    }
}
