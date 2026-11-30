<?php

namespace Tests\Feature;

use App\Services\CurrencyService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('currency.rates');
    }

    public function test_live_rates_are_used_when_the_service_answers(): void
    {
        Http::fake(['*' => Http::response(['rates' => ['EUR' => 0.5, 'IDR' => 20000]], 200)]);

        $svc = app(CurrencyService::class);
        $this->assertTrue($svc->isLive());
        $this->assertEqualsWithDelta(50.0, $svc->convert(100, 'USD', 'EUR'), 0.001);
        $this->assertEqualsWithDelta(200.0, $svc->convert(100, 'EUR', 'USD'), 0.001);
    }

    public function test_fallback_rates_are_used_when_the_service_fails(): void
    {
        Http::fake(['*' => Http::response('error', 500)]);

        $svc = app(CurrencyService::class);
        $this->assertFalse($svc->isLive());
        $this->assertEqualsWithDelta(config('currency_rates.JPY'), $svc->convert(1, 'USD', 'JPY'), 0.001);
    }

    public function test_fallback_rates_when_the_service_times_out(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

        $this->assertFalse(app(CurrencyService::class)->isLive());
    }

    public function test_every_listed_currency_has_a_fallback_rate(): void
    {
        foreach (Money::codes() as $code) {
            $this->assertArrayHasKey($code, config('currency_rates'), $code);
        }
    }

    public function test_user_can_choose_a_display_currency_and_it_is_validated(): void
    {
        Http::fake(['*' => Http::response('error', 500)]);
        $admin = $this->admin();

        $this->actingAs($admin)->post('/preferences/currency', ['currency' => 'EUR'])->assertRedirect();
        $this->assertSame('EUR', session('display_currency'));

        $this->actingAs($admin)->post('/preferences/currency', ['currency' => 'ZZZ'])->assertSessionHasErrors('currency');
        $this->actingAs($admin)->post('/preferences/currency', ['currency' => ''])->assertRedirect();
        $this->assertNull(session('display_currency'));
    }

    public function test_shipment_page_shows_the_converted_amount(): void
    {
        Http::fake(['*' => Http::response('error', 500)]);
        $s = $this->shipment(null, null, ['cargo_value' => 1000, 'cargo_value_currency' => 'USD']);

        $this->actingAs($this->admin())->withSession(['display_currency' => 'EUR'])
            ->get("/shipments/{$s->id}")->assertOk()->assertSee('USD 1,000.00')->assertSee('≈ EUR');
    }
}
