<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShipmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_can_create_a_shipment_with_items(): void
    {
        $op = $this->operator();

        $this->actingAs($op)->post('/shipments', $this->shipmentPayload([
            'items' => [['description' => 'LED panels', 'quantity' => 10], ['description' => 'Cables', 'quantity' => 5]],
        ]))->assertRedirect();

        $shipment = Shipment::firstOrFail();
        $this->assertSame(ShipmentStatus::Created, $shipment->current_status);
        $this->assertStringStartsWith('CT-', $shipment->shipment_number);
        $this->assertSame($op->id, $shipment->created_by);
        $this->assertCount(2, $shipment->items);
        $this->assertEquals($shipment->expected_arrival_at, $shipment->estimated_arrival_at);
    }

    public function test_status_cannot_be_chosen_by_the_client(): void
    {
        $this->actingAs($this->operator())->post('/shipments', $this->shipmentPayload(['current_status' => 'DELIVERED']));

        $this->assertSame(ShipmentStatus::Created, Shipment::firstOrFail()->current_status);
    }

    public function test_creation_is_validated(): void
    {
        $op = $this->operator();
        $same = \App\Models\Location::factory()->create();

        $this->actingAs($op)->post('/shipments', $this->shipmentPayload(['items' => []]))->assertSessionHasErrors('items');
        $this->actingAs($op)->post('/shipments', $this->shipmentPayload(['origin_id' => $same->id, 'destination_id' => $same->id]))->assertSessionHasErrors('destination_id');
        $this->actingAs($op)->post('/shipments', $this->shipmentPayload(['weight_kg' => 0]))->assertSessionHasErrors('weight_kg');
        $this->actingAs($op)->post('/shipments', $this->shipmentPayload([
            'expected_departure_at' => now()->addDays(5)->format('Y-m-d H:i'),
            'expected_arrival_at' => now()->addDays(2)->format('Y-m-d H:i'),
        ]))->assertSessionHasErrors('expected_arrival_at');
        $this->actingAs($op)->post('/shipments', $this->shipmentPayload(['items' => [['description' => 'x', 'quantity' => 0]]]))->assertSessionHasErrors('items.0.quantity');

        $this->assertSame(0, Shipment::count());
    }

    public function test_customer_cannot_create_a_shipment(): void
    {
        $this->actingAs($this->customer())->post('/shipments', $this->shipmentPayload())->assertForbidden();
        $this->actingAs($this->customer())->get('/shipments/create')->assertForbidden();
        $this->assertSame(0, Shipment::count());
    }

    public function test_customer_only_sees_own_shipments(): void
    {
        $me = $this->customer();
        $mine = $this->shipment($me);
        $other = $this->shipment();

        $this->actingAs($me)->get('/shipments')->assertOk()->assertSee($mine->shipment_number)->assertDontSee($other->shipment_number);
        $this->actingAs($me)->get("/shipments/{$mine->id}")->assertOk();
        $this->actingAs($me)->get("/shipments/{$other->id}")->assertForbidden();
    }

    public function test_operator_updates_only_own_or_assigned_shipments(): void
    {
        $owner = $this->operator();
        $stranger = $this->operator();
        $shipment = $this->shipment(null, $owner);

        $this->actingAs($stranger)->patch("/shipments/{$shipment->id}", ['cargo_type' => 'Hacked'])->assertForbidden();
        $this->assertNotSame('Hacked', $shipment->fresh()->cargo_type);

        $this->actingAs($owner)->patch("/shipments/{$shipment->id}", ['cargo_type' => 'Furniture'])->assertRedirect();
        $this->assertSame('Furniture', $shipment->fresh()->cargo_type);
    }

    public function test_admin_can_update_any_shipment_but_status_is_ignored(): void
    {
        $shipment = $this->shipment();

        $this->actingAs($this->admin())->patch("/shipments/{$shipment->id}", ['cargo_type' => 'Coffee', 'current_status' => 'DELIVERED'])->assertRedirect();

        $fresh = $shipment->fresh();
        $this->assertSame('Coffee', $fresh->cargo_type);
        $this->assertSame(ShipmentStatus::Created, $fresh->current_status);
    }

    public function test_update_validates_cross_field_rules(): void
    {
        $shipment = $this->shipment();

        $this->actingAs($this->admin())->patch("/shipments/{$shipment->id}", [
            'expected_arrival_at' => now()->subDay()->format('Y-m-d H:i'),
        ])->assertSessionHasErrors('expected_arrival_at');
    }

    public function test_only_admin_can_delete_and_only_created_shipments(): void
    {
        $shipment = $this->shipment();
        $this->actingAs($shipment->creator)->delete("/shipments/{$shipment->id}")->assertForbidden();

        $this->actingAs($this->admin())->delete("/shipments/{$shipment->id}")->assertRedirect('/shipments');
        $this->assertSoftDeleted($shipment);

        $moving = $this->shipment(null, null, ['current_status' => ShipmentStatus::InTransit]);
        $this->actingAs($this->admin())->delete("/shipments/{$moving->id}")->assertSessionHasErrors('shipment');
        $this->assertNotSoftDeleted($moving);
    }

    public function test_a_finished_shipment_cannot_be_edited(): void
    {
        $shipment = $this->shipment(null, null, ['current_status' => ShipmentStatus::Delivered, 'delivered_at' => now()]);

        $this->actingAs($this->admin())->patch("/shipments/{$shipment->id}", ['cargo_type' => 'Late edit'])->assertSessionHasErrors('shipment');
    }

    public function test_shipment_creation_is_written_to_the_audit_log(): void
    {
        $op = $this->operator();
        $this->actingAs($op)->post('/shipments', $this->shipmentPayload());

        $this->assertDatabaseHas('audit_logs', ['action' => 'shipment.created', 'user_id' => $op->id, 'entity_type' => 'Shipment']);
    }

    public function test_cargo_value_and_shipping_cost_accept_world_currencies(): void
    {
        $op = $this->operator();

        $this->actingAs($op)->post('/shipments', $this->shipmentPayload([
            'cargo_value' => 1500000, 'cargo_value_currency' => 'JPY',
            'shipping_cost' => 2300.5, 'shipping_cost_currency' => 'EUR',
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('shipments', ['cargo_value_currency' => 'JPY', 'shipping_cost_currency' => 'EUR']);
    }

    public function test_currency_must_be_a_known_code_and_pair_with_an_amount(): void
    {
        $op = $this->operator();

        $this->actingAs($op)->post('/shipments', $this->shipmentPayload(['cargo_value' => 100, 'cargo_value_currency' => 'XXX']))
            ->assertSessionHasErrors('cargo_value_currency');
        $this->actingAs($op)->post('/shipments', $this->shipmentPayload(['shipping_cost' => 100]))
            ->assertSessionHasErrors('shipping_cost_currency');
        $this->actingAs($op)->post('/shipments', $this->shipmentPayload(['cargo_value_currency' => 'USD']))
            ->assertSessionHasErrors('cargo_value');
        $this->actingAs($op)->post('/shipments', $this->shipmentPayload(['shipping_cost' => -5, 'shipping_cost_currency' => 'USD']))
            ->assertSessionHasErrors('shipping_cost');
    }

    public function test_money_is_formatted_with_the_currency_decimals(): void
    {
        $this->assertSame('USD 1,250.50', \App\Support\Money::format(1250.5, 'USD'));
        $this->assertSame('IDR 950,000,000', \App\Support\Money::format(950000000, 'IDR'));
        $this->assertSame('–', \App\Support\Money::format(null, null));
    }
}
