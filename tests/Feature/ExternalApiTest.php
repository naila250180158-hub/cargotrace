<?php

namespace Tests\Feature;

use App\Services\GeocodingService;
use App\Services\WeatherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** External APIs are always faked: tests never touch the real internet. */
class ExternalApiTest extends TestCase
{
    use RefreshDatabase;

    // ---- geocoding ------------------------------------------------------

    public function test_geocoding_returns_places_with_coordinates(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([
            ['display_name' => 'Rotterdam, Netherlands', 'lat' => '51.9225', 'lon' => '4.47917'],
        ])]);

        $r = app(GeocodingService::class)->search('Rotterdam');

        $this->assertTrue($r['available']);
        $this->assertSame(51.9225, $r['results'][0]['latitude']);
        $this->assertSame(4.47917, $r['results'][0]['longitude']);
        Http::assertSent(fn ($req) => $req->hasHeader('User-Agent') && str_contains($req->url(), 'q=Rotterdam'));
    }

    public function test_geocoding_handles_a_timeout(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: timeout'));

        $r = app(GeocodingService::class)->search('Rotterdam');

        $this->assertFalse($r['available']);
        $this->assertStringContainsString('did not respond', $r['message']);
    }

    public function test_geocoding_handles_an_error_response(): void
    {
        Http::fake(['*' => Http::response('Server error', 500)]);

        $r = app(GeocodingService::class)->search('Rotterdam');

        $this->assertFalse($r['available']);
        $this->assertStringContainsString('500', $r['message']);
    }

    public function test_geocoding_handles_an_empty_result(): void
    {
        Http::fake(['*' => Http::response([])]);

        $r = app(GeocodingService::class)->search('Atlantis');

        $this->assertFalse($r['available']);
        $this->assertStringContainsString('No place found', $r['message']);
    }

    public function test_geocoding_handles_incomplete_data(): void
    {
        Http::fake(['*' => Http::response([['display_name' => 'No coordinates here']])]);

        $r = app(GeocodingService::class)->search('Brokenville');

        $this->assertFalse($r['available']);
        $this->assertStringContainsString('incomplete', $r['message']);
    }

    public function test_geocoding_rejects_very_short_queries_without_calling_the_api(): void
    {
        Http::fake();

        $this->assertFalse(app(GeocodingService::class)->search('ab')['available']);
        Http::assertNothingSent();
    }

    public function test_geocoding_results_are_cached(): void
    {
        Http::fake(['*' => Http::response([['display_name' => 'Hamburg', 'lat' => '53.55', 'lon' => '9.99']])]);

        app(GeocodingService::class)->search('Hamburg');
        app(GeocodingService::class)->search('Hamburg');

        Http::assertSentCount(1);
    }

    public function test_geocode_endpoint_for_staff_never_crashes_when_the_service_fails(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->actingAs($this->operator())->getJson('/geocode?q=Rotterdam')
            ->assertOk()->assertJson(['available' => false]);
        $this->actingAs($this->operator())->getJson('/geocode?q=a')->assertStatus(422);
    }

    // ---- weather --------------------------------------------------------

    public function test_weather_is_parsed_and_marked_informational(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::response([
            'current' => ['time' => '2026-06-01T12:00', 'temperature_2m' => 28.4, 'wind_speed_10m' => 14.2, 'precipitation' => 0.0, 'weather_code' => 2],
        ])]);

        $r = app(WeatherService::class)->current(6.95, 79.84);

        $this->assertTrue($r['available']);
        $this->assertSame(28.4, $r['data']['temperature_c']);
        $this->assertSame('Partly cloudy', $r['data']['condition']);
        $this->assertStringContainsString('not used to predict delays', $r['data']['note']);
    }

    public function test_weather_handles_a_timeout(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $r = app(WeatherService::class)->current(1, 1);

        $this->assertFalse($r['available']);
        $this->assertStringContainsString('did not respond', $r['message']);
    }

    public function test_weather_handles_an_error_response(): void
    {
        Http::fake(['*' => Http::response(['reason' => 'bad'], 500)]);

        $r = app(WeatherService::class)->current(2, 2);

        $this->assertFalse($r['available']);
        $this->assertStringContainsString('500', $r['message']);
    }

    public function test_weather_handles_empty_data(): void
    {
        Http::fake(['*' => Http::response(['current' => []])]);

        $r = app(WeatherService::class)->current(3, 3);

        $this->assertFalse($r['available']);
        $this->assertStringContainsString('No weather data', $r['message']);
    }

    public function test_weather_rejects_invalid_coordinates_without_calling_the_api(): void
    {
        Http::fake();

        $this->assertFalse(app(WeatherService::class)->current(123, 10)['available']);
        Http::assertNothingSent();
    }

    public function test_weather_api_key_comes_from_configuration_not_code(): void
    {
        config(['services.weather.api_key' => 'test-key-123']);
        Http::fake(['*' => Http::response(['current' => ['temperature_2m' => 20.0, 'weather_code' => 0]])]);

        app(WeatherService::class)->current(10, 10);

        Http::assertSent(fn ($req) => str_contains($req->url(), 'apikey=test-key-123'));
    }

    public function test_shipment_weather_endpoint_answers_even_when_the_service_is_down(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));
        $customer = $this->customer();
        $s = $this->shipment($customer);

        $this->actingAs($customer)->getJson("/shipments/{$s->id}/weather")
            ->assertOk()->assertJson(['available' => false]);
        $this->actingAs($this->customer())->getJson("/shipments/{$s->id}/weather")->assertForbidden();
    }

    public function test_map_data_endpoint_returns_origin_destination_and_points(): void
    {
        $op = $this->operator();
        $s = $this->shipment(null, $op, ['current_status' => \App\Enums\ShipmentStatus::InTransit]);
        $s->trackingEvents()->create([
            'event_type' => 'LOCATION_UPDATE', 'status' => 'IN_TRANSIT', 'latitude' => 12.7, 'longitude' => 45.2,
            'location_name' => 'Gulf of Aden', 'occurred_at' => now()->subDay(), 'created_by' => $op->id,
        ]);
        $s->trackingEvents()->create([
            'event_type' => 'NOTE', 'status' => 'IN_TRANSIT', 'occurred_at' => now()->subHours(2), 'created_by' => $op->id,
        ]);

        $this->actingAs($op)->getJson("/shipments/{$s->id}/map-data")->assertOk()
            ->assertJsonStructure(['origin' => ['lat', 'lng', 'name'], 'destination' => ['lat', 'lng', 'name'], 'points'])
            ->assertJsonCount(1, 'points')            // the note has no coordinates
            ->assertJsonPath('points.0.location', 'Gulf of Aden');
    }
}
