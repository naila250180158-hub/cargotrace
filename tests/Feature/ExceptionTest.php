<?php

namespace Tests\Feature;

use App\Enums\ExceptionStatus;
use App\Models\ShipmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExceptionTest extends TestCase
{
    use RefreshDatabase;

    private function report($user, $shipment, array $o = [])
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/shipments/{$shipment->id}/exceptions", $o + [
            'type' => 'CUSTOMS_HOLD', 'severity' => 'HIGH', 'description' => 'Documents requested by customs.',
        ]);
    }

    public function test_operator_reports_an_exception(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);

        $this->report($op, $s)->assertCreated()->assertJsonPath('data.status', 'OPEN')->assertJsonPath('data.type', 'CUSTOMS_HOLD');

        $e = ShipmentException::firstOrFail();
        $this->assertNotNull($e->detected_at);
        $this->assertNull($e->resolved_at);
    }

    public function test_reporting_adds_an_exception_event_to_the_timeline(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);

        $this->report($op, $s)->assertCreated();

        $event = $s->trackingEvents()->first();
        $this->assertTrue($event->is_exception);
        $this->assertSame('EXCEPTION_REPORTED', $event->event_type->value);
    }

    public function test_customer_is_notified_and_admins_are_alerted_on_high_severity(): void
    {
        $op = $this->operator();
        $admin = $this->admin();
        $customer = $this->customer();
        $s = $this->shipment($customer, $op);

        $this->report($op, $s)->assertCreated();

        $this->assertSame(1, $customer->notifications()->count());
        $this->assertSame(1, $admin->notifications()->count());
    }

    public function test_low_severity_does_not_alert_admins(): void
    {
        $op = $this->operator();
        $admin = $this->admin();
        $s = $this->shipment(null, $op);

        $this->report($op, $s, ['severity' => 'LOW'])->assertCreated();

        $this->assertSame(0, $admin->notifications()->count());
    }

    public function test_invalid_type_or_severity_is_rejected(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);

        $this->report($op, $s, ['type' => 'ALIEN_ABDUCTION'])->assertStatus(422)->assertJsonValidationErrors('type');
        $this->report($op, $s, ['severity' => 'CATASTROPHIC'])->assertStatus(422)->assertJsonValidationErrors('severity');
        $this->report($op, $s, ['description' => ''])->assertStatus(422)->assertJsonValidationErrors('description');
        $this->assertSame(0, ShipmentException::count());
    }

    public function test_exception_flows_open_investigating_resolved(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);
        $id = $this->report($op, $s, ['detected_at' => now()->subHours(10)->format('Y-m-d H:i:s')])->json('data.id');

        $this->patchJson("/api/exceptions/{$id}", ['status' => 'INVESTIGATING'])->assertOk()->assertJsonPath('data.status', 'INVESTIGATING');

        $this->patchJson("/api/exceptions/{$id}", ['status' => 'RESOLVED', 'resolution_notes' => 'Documents delivered, cleared.'])
            ->assertOk()->assertJsonPath('data.status', 'RESOLVED');

        $e = ShipmentException::findOrFail($id);
        $this->assertNotNull($e->resolved_at);
        $this->assertSame($op->id, $e->resolved_by);
        $this->assertEqualsWithDelta(10.0, $e->resolutionHours(), 0.1);
        $this->assertSame(2, $s->trackingEvents()->count(), 'reported + resolved events');
    }

    public function test_resolving_needs_resolution_notes(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);
        $id = $this->report($op, $s)->json('data.id');

        $this->patchJson("/api/exceptions/{$id}", ['status' => 'RESOLVED'])->assertStatus(422)->assertJsonValidationErrors('resolution_notes');
        $this->assertSame(ExceptionStatus::Open, ShipmentException::find($id)->status);
    }

    public function test_a_resolved_exception_cannot_be_reopened(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);
        $id = $this->report($op, $s)->json('data.id');
        $this->patchJson("/api/exceptions/{$id}", ['status' => 'RESOLVED', 'resolution_notes' => 'done'])->assertOk();

        $this->patchJson("/api/exceptions/{$id}", ['status' => 'OPEN'])->assertStatus(422);
        $this->patchJson("/api/exceptions/{$id}", ['status' => 'INVESTIGATING'])->assertStatus(422);
    }

    public function test_status_cannot_go_backwards(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);
        $id = $this->report($op, $s)->json('data.id');
        $this->patchJson("/api/exceptions/{$id}", ['status' => 'INVESTIGATING'])->assertOk();

        $this->patchJson("/api/exceptions/{$id}", ['status' => 'OPEN'])->assertStatus(422)->assertJsonValidationErrors('status');
    }

    public function test_customer_cannot_report_or_update_exceptions(): void
    {
        $customer = $this->customer();
        $op = $this->operator();
        $s = $this->shipment($customer, $op);
        $id = $this->report($op, $s)->json('data.id');

        $this->report($customer, $s)->assertForbidden();
        $this->patchJson("/api/exceptions/{$id}", ['status' => 'INVESTIGATING'])->assertForbidden();
    }

    public function test_customer_can_read_exceptions_of_own_shipment_only(): void
    {
        $customer = $this->customer();
        $op = $this->operator();
        $mine = $this->shipment($customer, $op);
        $other = $this->shipment(null, $op);
        $this->report($op, $mine)->assertCreated();
        $this->report($op, $other)->assertCreated();

        Sanctum::actingAs($customer);
        $this->getJson("/api/shipments/{$mine->id}/exceptions")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/shipments/{$other->id}/exceptions")->assertForbidden();
    }

    public function test_unassigned_operator_cannot_manage_exceptions(): void
    {
        $s = $this->shipment();

        $this->report($this->operator(), $s)->assertForbidden();
    }

    public function test_exception_is_written_to_the_audit_log(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);
        $this->report($op, $s)->assertCreated();

        $this->assertDatabaseHas('audit_logs', ['action' => 'exception.reported', 'user_id' => $op->id]);
    }

    public function test_web_form_reports_an_exception(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op);

        $this->actingAs($op)->post("/shipments/{$s->id}/exceptions", ['type' => 'WEATHER_DELAY', 'severity' => 'LOW', 'description' => 'Storm'])
            ->assertRedirect("/shipments/{$s->id}");

        $this->assertDatabaseHas('shipment_exceptions', ['shipment_id' => $s->id, 'type' => 'WEATHER_DELAY']);
    }
}
