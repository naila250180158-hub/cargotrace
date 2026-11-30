<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_language_is_indonesian(): void
    {
        $this->actingAs($this->admin())->get('/dashboard')->assertOk()->assertSee('Pengiriman baru');
    }

    public function test_user_can_switch_to_english_and_back(): void
    {
        $user = $this->admin();

        $this->actingAs($user)->post('/language/en')->assertRedirect();
        $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('New shipment')->assertSee('Live Tracker');

        $this->actingAs($user)->post('/language/id')->assertRedirect();
        $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('Pelacak langsung');
    }

    public function test_unsupported_language_is_rejected(): void
    {
        $this->post('/language/fr')->assertNotFound();
    }

    public function test_switch_works_before_login(): void
    {
        $this->post('/language/en')->assertRedirect();
        $this->get('/login')->assertOk()->assertSee('Interface language', false);
    }

    public function test_shipments_and_live_tracker_pages_follow_the_language(): void
    {
        $user = $this->admin();
        $this->actingAs($user)->post('/language/en');

        $this->actingAs($user)->get('/shipments')->assertOk()->assertSee('All statuses')->assertSee('Estimated arrival');
        $this->actingAs($user)->get('/live-tracker')->assertOk()->assertSee('Global cargo route map');
        $this->get('/track')->assertOk()->assertSee('Public Tracking Portal');
    }

    public function test_management_pages_follow_the_language(): void
    {
        $user = $this->admin();
        $this->actingAs($user)->post('/language/en');

        $this->actingAs($user)->get('/carriers')->assertOk()->assertSee('Add carrier');
        $this->actingAs($user)->get('/locations')->assertOk()->assertSee('Add location');
        $this->actingAs($user)->get('/users')->assertOk()->assertSee('New user');
        $this->actingAs($user)->get('/shipments/create')->assertOk()->assertSee('Create shipment');
    }

    public function test_flash_messages_and_pages_follow_the_language(): void
    {
        $user = $this->admin();
        $this->actingAs($user)->post('/language/en');

        $this->actingAs($user)->post('/carriers', ['name' => 'Test Line', 'code' => 'TST', 'is_active' => 1])
            ->assertRedirect(route('carriers.index'));
        $this->actingAs($user)->get('/carriers')->assertSee('Carrier created.');
        $this->actingAs($user)->get('/audit-log')->assertOk()->assertSee('Who did what');
        $this->actingAs($user)->get('/notifications')->assertOk()->assertSee('No notifications.');
    }
}
