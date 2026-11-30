<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use App\Models\Location;
use App\Models\Shipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrackingTest extends TestCase
{
    use RefreshDatabase;

    private function post_event($user, Shipment $s, array $data)
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/shipments/{$s->id}/tracking", $data);
    }

    private function statusEvent(string $status, int $hoursAgo): array
    {
        return ['event_type' => 'STATUS_CHANGE', 'status' => $status, 'occurred_at' => now()->subHours($hoursAgo)->format('Y-m-d H:i:s')];
    }

    public function test_full_valid_lifecycle(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);

        foreach (['BOOKED' => 50, 'PICKED_UP' => 40, 'IN_TRANSIT' => 30, 'DELIVERED' => 2] as $status => $h) {
            $this->post_event($op, $s, $this->statusEvent($status, $h))->assertCreated();
            $this->assertSame($status, $s->fresh()->current_status->value);
        }

        $s->refresh();
        $this->assertNotNull($s->actual_departure_at);
        $this->assertNotNull($s->delivered_at);
        $this->assertSame(4, $s->trackingEvents()->count());
    }

    public function test_invalid_transition_is_rejected_and_status_is_unchanged(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);

        $this->post_event($op, $s, $this->statusEvent('DELIVERED', 1))
            ->assertStatus(422)->assertJsonValidationErrors('status')->assertJson(['success' => false]);

        $this->assertSame(ShipmentStatus::Created, $s->fresh()->current_status);
        $this->assertSame(0, $s->trackingEvents()->count());
    }

    public function test_status_cannot_skip_steps(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op, ['current_status' => ShipmentStatus::Booked]);

        $this->post_event($op, $s, $this->statusEvent('IN_TRANSIT', 1))->assertStatus(422);
    }

    public function test_delivered_is_terminal(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op, ['current_status' => ShipmentStatus::Delivered, 'delivered_at' => now()->subDay()]);

        $this->post_event($op, $s, $this->statusEvent('CREATED', 1))->assertStatus(422);
        $this->post_event($op, $s, ['event_type' => 'NOTE', 'occurred_at' => now()->format('Y-m-d H:i:s'), 'description' => 'x'])->assertStatus(422);
        $this->assertSame(ShipmentStatus::Delivered, $s->fresh()->current_status);
    }

    public function test_cancelled_is_only_possible_before_pickup(): void
    {
        $op = $this->operator();
        $booked = $this->shipment(null, $op, ['current_status' => ShipmentStatus::Booked]);
        $moving = $this->shipment(null, $op, ['current_status' => ShipmentStatus::InTransit]);

        $this->post_event($op, $booked, $this->statusEvent('CANCELLED', 1))->assertCreated();
        $this->post_event($op, $moving, $this->statusEvent('CANCELLED', 1))->assertStatus(422);
    }

    public function test_event_time_must_not_be_in_the_future(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);

        $this->post_event($op, $s, ['event_type' => 'STATUS_CHANGE', 'status' => 'BOOKED', 'occurred_at' => now()->addDay()->format('Y-m-d H:i:s')])
            ->assertStatus(422)->assertJsonValidationErrors('occurred_at');
    }

    public function test_event_time_must_not_be_earlier_than_the_latest_event(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);

        $this->post_event($op, $s, $this->statusEvent('BOOKED', 5))->assertCreated();
        $this->post_event($op, $s, $this->statusEvent('PICKED_UP', 10))->assertStatus(422)->assertJsonValidationErrors('occurred_at');

        $this->assertSame(ShipmentStatus::Booked, $s->fresh()->current_status);
    }

    public function test_location_update_needs_a_moving_shipment(): void
    {
        $op = $this->operator();
        $created = $this->shipment(null, $op);
        $moving = $this->shipment(null, $op, ['current_status' => ShipmentStatus::InTransit]);
        $payload = ['event_type' => 'LOCATION_UPDATE', 'occurred_at' => now()->subHour()->format('Y-m-d H:i:s'), 'latitude' => 12.7, 'longitude' => 45.2];

        $this->post_event($op, $created, $payload)->assertStatus(422);
        $this->post_event($op, $moving, $payload)->assertCreated();
    }

    public function test_history_is_append_only(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);

        $this->post_event($op, $s, $this->statusEvent('BOOKED', 10))->assertCreated();
        $first = $s->trackingEvents()->first();

        $this->post_event($op, $s, $this->statusEvent('PICKED_UP', 5))->assertCreated();

        $this->assertSame(2, $s->trackingEvents()->count());
        $this->assertSame('BOOKED', $first->fresh()->status->value, 'the old event keeps its own status');
    }

    public function test_current_location_is_the_newest_event_with_coordinates(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op, ['current_status' => ShipmentStatus::InTransit]);

        $this->post_event($op, $s, ['event_type' => 'LOCATION_UPDATE', 'occurred_at' => now()->subHours(10)->format('Y-m-d H:i:s'), 'latitude' => 2.5, 'longitude' => 101.0, 'location_name' => 'Malacca Strait'])->assertCreated();
        $this->post_event($op, $s, ['event_type' => 'LOCATION_UPDATE', 'occurred_at' => now()->subHours(5)->format('Y-m-d H:i:s'), 'latitude' => 6.9, 'longitude' => 79.8, 'location_name' => 'Off Colombo'])->assertCreated();
        $this->post_event($op, $s, ['event_type' => 'NOTE', 'occurred_at' => now()->subHour()->format('Y-m-d H:i:s'), 'description' => 'No position in this note'])->assertCreated();

        $this->assertSame('Off Colombo', $s->currentLocationEvent()->location_name);
    }

    public function test_location_from_master_data_copies_its_coordinates(): void
    {
        $op = $this->operator();
        $port = Location::factory()->create(['latitude' => 51.9490, 'longitude' => 4.1420, 'name' => 'Rotterdam']);
        $s = $this->shipment(null, $op, ['current_status' => ShipmentStatus::InTransit]);

        $this->post_event($op, $s, ['event_type' => 'LOCATION_UPDATE', 'occurred_at' => now()->subHour()->format('Y-m-d H:i:s'), 'location_id' => $port->id])->assertCreated()
            ->assertJsonPath('data.latitude', 51.949)->assertJsonPath('data.location_name', 'Rotterdam');
    }

    public function test_coordinates_are_validated(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op, ['current_status' => ShipmentStatus::InTransit]);

        $this->post_event($op, $s, ['event_type' => 'LOCATION_UPDATE', 'occurred_at' => now()->subHour()->format('Y-m-d H:i:s'), 'latitude' => 120, 'longitude' => 45])
            ->assertStatus(422)->assertJsonValidationErrors('latitude');
    }

    public function test_unassigned_operator_cannot_add_events(): void
    {
        $s = $this->shipment();

        $this->post_event($this->operator(), $s, $this->statusEvent('BOOKED', 1))->assertForbidden();
        $this->assertSame(0, $s->trackingEvents()->count());
    }

    public function test_customer_cannot_add_events(): void
    {
        $customer = $this->customer();
        $s = $this->shipment($customer);

        $this->post_event($customer, $s, $this->statusEvent('BOOKED', 1))->assertForbidden();
    }

    public function test_timeline_is_chronological_and_limited_to_the_owner(): void
    {
        $op = $this->operator();
        $customer = $this->customer();
        $s = $this->shipment($customer, $op);
        $this->post_event($op, $s, $this->statusEvent('BOOKED', 20))->assertCreated();
        $this->post_event($op, $s, $this->statusEvent('PICKED_UP', 10))->assertCreated();

        Sanctum::actingAs($customer);
        $res = $this->getJson("/api/shipments/{$s->id}/tracking")->assertOk();
        $this->assertSame(['BOOKED', 'PICKED_UP'], collect($res->json('data'))->pluck('status')->all());

        Sanctum::actingAs($this->customer());
        $this->getJson("/api/shipments/{$s->id}/tracking")->assertForbidden();
    }

    public function test_status_change_notifies_the_customer(): void
    {
        $op = $this->operator();
        $customer = $this->customer();
        $s = $this->shipment($customer, $op);

        $this->post_event($op, $s, $this->statusEvent('BOOKED', 1))->assertCreated();

        $this->assertSame(1, $customer->notifications()->count());
        $this->assertStringContainsString('Dipesan', $customer->notifications()->first()->data['message']);
    }

    public function test_new_eta_can_be_sent_with_an_event(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op, ['current_status' => ShipmentStatus::InTransit]);
        $newEta = now()->addDays(25)->format('Y-m-d H:i:s');

        $this->post_event($op, $s, ['event_type' => 'NOTE', 'occurred_at' => now()->subHour()->format('Y-m-d H:i:s'), 'estimated_arrival_at' => $newEta])->assertCreated();

        $this->assertSame($newEta, $s->fresh()->estimated_arrival_at->format('Y-m-d H:i:s'));
    }
}
