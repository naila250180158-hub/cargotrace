<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Access control is enforced on the server for every role - not only by hiding buttons. */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_pages_are_admin_only(): void
    {
        $pages = ['/users', '/carriers', '/locations', '/audit-log'];

        foreach ($pages as $url) {
            $this->actingAs($this->admin())->get($url)->assertOk();
            $this->actingAs($this->operator())->get($url)->assertForbidden();
            $this->actingAs($this->customer())->get($url)->assertForbidden();
        }
    }

    public function test_only_staff_can_use_the_geocoding_lookup(): void
    {
        $this->actingAs($this->customer())->getJson('/geocode?q=Rotterdam')->assertForbidden();
    }

    public function test_user_management_actions_are_admin_only(): void
    {
        $target = $this->customer();

        $this->actingAs($this->operator())->post('/users', ['name' => 'X', 'email' => 'x@test.com', 'role' => 'admin', 'password' => 'password123'])->assertForbidden();
        $this->actingAs($this->operator())->delete("/users/{$target->id}")->assertForbidden();
        $this->actingAs($this->customer())->patch("/users/{$target->id}", ['name' => 'Y', 'email' => 'y@test.com', 'role' => 'admin'])->assertForbidden();

        $this->assertSame('customer', $target->fresh()->role->value);
    }

    public function test_admin_can_create_users_with_a_role(): void
    {
        $this->actingAs($this->admin())->post('/users', [
            'name' => 'New Operator', 'email' => 'newop@test.com', 'role' => 'operator', 'password' => 'password123',
        ])->assertRedirect('/users');

        $this->assertSame('operator', User::where('email', 'newop@test.com')->first()->role->value);
    }

    public function test_admin_cannot_change_own_role_or_delete_self(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put("/users/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'role' => 'customer'])->assertSessionHasErrors('role');
        $this->actingAs($admin)->delete("/users/{$admin->id}")->assertSessionHasErrors('delete');
        $this->assertSame('admin', $admin->fresh()->role->value);
    }

    public function test_role_is_not_mass_assignable(): void
    {
        $user = new User(['name' => 'X', 'email' => 'x@test.com', 'password' => 'p', 'role' => 'admin']);

        $this->assertNull($user->role, 'role must be ignored by mass assignment');
    }

    public function test_carrier_and_location_changes_are_admin_only_in_the_api(): void
    {
        $payload = ['name' => 'Test Lines', 'code' => 'TST'];

        Sanctum::actingAs($this->operator());
        $this->postJson('/api/carriers', $payload)->assertForbidden();
        $this->getJson('/api/carriers')->assertOk();   // staff may read

        Sanctum::actingAs($this->customer());
        $this->getJson('/api/carriers')->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->postJson('/api/carriers', $payload)->assertCreated();
        $this->assertSame(1, Carrier::count());
    }

    public function test_location_creation_validates_coordinates(): void
    {
        Sanctum::actingAs($this->admin());

        $this->postJson('/api/locations', ['name' => 'Nowhere', 'code' => 'NOWHR', 'type' => 'port', 'country' => 'X', 'latitude' => 95, 'longitude' => 10])
            ->assertStatus(422)->assertJsonValidationErrors('latitude');
        $this->postJson('/api/locations', ['name' => 'Rotterdam', 'code' => 'NLRTM', 'type' => 'port', 'country' => 'Netherlands', 'latitude' => 51.949, 'longitude' => 4.142])
            ->assertCreated();
    }

    public function test_carrier_code_must_be_unique(): void
    {
        Carrier::factory()->create(['code' => 'DUP']);

        Sanctum::actingAs($this->admin());
        $this->postJson('/api/carriers', ['name' => 'Another', 'code' => 'DUP'])->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_used_carriers_and_locations_cannot_be_deleted(): void
    {
        $s = $this->shipment();

        $this->actingAs($this->admin())->delete("/carriers/{$s->carrier_id}")->assertSessionHasErrors('delete');
        $this->actingAs($this->admin())->delete("/locations/{$s->origin_id}")->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('carriers', ['id' => $s->carrier_id]);
    }

    public function test_audit_log_is_admin_only_and_lists_actions(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/users', ['name' => 'Audit Me', 'email' => 'audit@test.com', 'role' => 'customer', 'password' => 'password123']);

        $this->actingAs($admin)->get('/audit-log')->assertOk()->assertSee('user.created');
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created', 'user_id' => $admin->id]);
    }

    public function test_audit_entries_never_contain_passwords(): void
    {
        $this->actingAs($this->admin())->post('/users', ['name' => 'Pw', 'email' => 'pw@test.com', 'role' => 'customer', 'password' => 'supersecret99']);

        foreach (\App\Models\AuditLog::all() as $log) {
            $this->assertStringNotContainsString('supersecret99', json_encode($log->new_values));
        }
    }

    public function test_notifications_are_private(): void
    {
        $a = $this->customer();
        $b = $this->customer();
        $s = $this->shipment($a);
        app(\App\Services\NotificationService::class)->shipmentEvent($s, 'Hello', 'Only for A');
        $id = $a->notifications()->first()->id;

        $this->actingAs($b)->get("/notifications/{$id}/open")->assertNotFound();
        $this->actingAs($a)->get("/notifications/{$id}/open")->assertRedirect("/shipments/{$s->id}");
        $this->assertNotNull($a->notifications()->first()->read_at);
    }

    public function test_server_errors_hide_internal_details_in_the_api(): void
    {
        Sanctum::actingAs($this->customer());

        $res = $this->getJson('/api/shipments/999999')->assertNotFound()->assertJson(['success' => false]);
        $this->assertArrayNotHasKey('trace', $res->json());
        $this->assertArrayNotHasKey('exception', $res->json());
    }
}
