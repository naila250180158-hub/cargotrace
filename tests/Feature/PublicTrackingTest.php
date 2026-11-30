<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_can_open_the_tracking_page(): void
    {
        $this->get('/track')->assertOk()->assertSee('Portal Pelacakan Publik');
    }

    public function test_known_number_shows_progress_but_no_private_data(): void
    {
        $customer = $this->customer();
        $s = $this->shipment($customer, null, ['current_status' => ShipmentStatus::InTransit, 'cargo_value' => 5000, 'cargo_value_currency' => 'USD']);

        $this->get('/track?number='.strtolower($s->shipment_number))
            ->assertOk()
            ->assertSee($s->shipment_number)
            ->assertSee('Dalam perjalanan')
            ->assertDontSee($customer->name)
            ->assertDontSee('USD 5,000');
    }

    public function test_unknown_number_is_reported_without_error(): void
    {
        $this->get('/track?number=CT-NOPE-0000')->assertOk()->assertSee('tidak ditemukan');
    }

    public function test_public_map_data_hides_private_fields_and_404s_when_unknown(): void
    {
        $s = $this->shipment();

        $json = $this->getJson("/track/{$s->shipment_number}/map")->assertOk()->json();
        $this->assertArrayHasKey('origin', $json);
        $this->assertArrayNotHasKey('customer', $json);

        $this->getJson('/track/NOPE/map')->assertNotFound()->assertJson(['success' => false]);
    }

    public function test_tracking_is_rate_limited(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->get('/track')->assertOk();
        }
        $this->get('/track')->assertStatus(429);
    }

    public function test_live_tracker_needs_login(): void
    {
        $this->get('/live-tracker')->assertRedirect('/login');
        $this->actingAs($this->customer())->get('/live-tracker')->assertOk()->assertSee('Pelacak langsung');
    }
}
