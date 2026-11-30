<?php

namespace App\Support;

class Money
{
    /** @return array<string, string> code => "CODE – name" for <select> options */
    public static function options(): array
    {
        return collect(config('currencies'))->map(fn ($c, $code) => "{$code} – {$c[0]}")->all();
    }

    /** @return list<string> allowed ISO codes (used by validation) */
    public static function codes(): array
    {
        return array_keys(config('currencies'));
    }

    /** The currency the logged-in user chose for display (null = show original amounts only). */
    public static function displayCurrency(): ?string
    {
        $code = session('display_currency');

        return $code && isset(config('currencies')[$code]) ? $code : null;
    }

    /** "EUR 1,000.00 (≈ USD 1,087.00)" when a display currency is chosen and differs. */
    public static function withDisplay(float|int|string|null $amount, ?string $currency): string
    {
        $text = self::format($amount, $currency);
        $to = self::displayCurrency();
        if ($amount === null || $amount === '' || $currency === null || $to === null || $to === $currency) {
            return $text;
        }
        $converted = app(\App\Services\CurrencyService::class)->convert((float) $amount, $currency, $to);

        return $converted === null ? $text : $text.' (≈ '.self::format($converted, $to).')';
    }

    /** "USD 1,250.50" – decimals follow the currency (JPY/IDR have none). */
    public static function format(float|int|string|null $amount, ?string $currency): string
    {
        if ($amount === null || $amount === '' || $currency === null) {
            return '–';
        }
        $decimals = config("currencies.{$currency}.1", 2);

        return $currency.' '.number_format((float) $amount, $decimals, '.', ',');
    }
}
