<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Converts amounts between currencies for DISPLAY only (stored values never change).
 * Live rates come from the free Frankfurter API (ECB data, no key); static fallback rates
 * in config/currency_rates.php cover currencies the API does not offer or when it is down.
 */
class CurrencyService
{
    /** @return array{rates: array<string, float>, live: bool} units per 1 USD */
    public function rates(): array
    {
        return Cache::remember('currency.rates', now()->addHours(12), function () {
            $rates = config('currency_rates');
            $live = false;

            try {
                $res = Http::timeout((int) config('services.rates.timeout', 5))
                    ->acceptJson()->get(config('services.rates.url', 'https://api.frankfurter.app/latest'), ['from' => 'USD']);

                if ($res->successful() && is_array($res->json('rates')) && $res->json('rates')) {
                    foreach ($res->json('rates') as $code => $value) {
                        if (is_numeric($value) && $value > 0 && isset($rates[$code])) {
                            $rates[$code] = (float) $value;
                            $live = true;
                        }
                    }
                }
            } catch (Throwable) {
                // keep the fallback table
            }

            return ['rates' => $rates, 'live' => $live];
        });
    }

    public function convert(float $amount, string $from, string $to): ?float
    {
        $rates = $this->rates()['rates'];
        if (! isset($rates[$from], $rates[$to])) {
            return null;
        }

        return $amount / $rates[$from] * $rates[$to];
    }

    public function isLive(): bool
    {
        return $this->rates()['live'];
    }
}
