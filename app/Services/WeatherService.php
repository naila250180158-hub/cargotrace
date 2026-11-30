<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Current weather at a coordinate via Open-Meteo.
 * Business use: operators see conditions at the shipment's last known position.
 * INFORMATION ONLY - it is not used to predict or explain delays.
 */
class WeatherService
{
    private const CODES = [
        0 => 'Clear sky', 1 => 'Mainly clear', 2 => 'Partly cloudy', 3 => 'Overcast',
        45 => 'Fog', 48 => 'Rime fog', 51 => 'Light drizzle', 53 => 'Drizzle', 55 => 'Heavy drizzle',
        61 => 'Light rain', 63 => 'Rain', 65 => 'Heavy rain', 71 => 'Light snow', 73 => 'Snow', 75 => 'Heavy snow',
        80 => 'Rain showers', 81 => 'Heavy showers', 82 => 'Violent showers', 95 => 'Thunderstorm',
        96 => 'Thunderstorm with hail', 99 => 'Severe thunderstorm',
    ];

    /**
     * @return array{available: bool, data: ?array<string, mixed>, message: ?string}
     */
    public function current(float $lat, float $lng): array
    {
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return $this->fail('Invalid coordinates.');
        }

        $key = sprintf('weather:%.2f:%.2f', $lat, $lng);
        if ($cached = Cache::get($key)) {
            return $cached;
        }

        $params = [
            'latitude' => $lat, 'longitude' => $lng,
            'current' => 'temperature_2m,wind_speed_10m,precipitation,weather_code',
        ];
        if ($apiKey = config('services.weather.api_key')) {
            $params['apikey'] = $apiKey; // the key lives in .env, never in the repository
        }

        try {
            $response = Http::timeout((int) config('services.weather.timeout'))->acceptJson()
                ->get(config('services.weather.url'), $params)->throw();
        } catch (ConnectionException $e) {
            Log::warning('Weather timeout/connection error: '.$e->getMessage());

            return $this->fail('Weather service did not respond in time.');
        } catch (RequestException $e) {
            Log::warning('Weather HTTP error: '.$e->getMessage());

            return $this->fail('Weather service returned an error ('.$e->response->status().').');
        }

        $current = $response->json('current');
        if (! is_array($current) || ! isset($current['temperature_2m'])) {
            return $this->fail('No weather data available for this position.');
        }

        $out = [
            'available' => true,
            'message' => null,
            'data' => [
                'temperature_c' => $current['temperature_2m'],
                'wind_kmh' => $current['wind_speed_10m'] ?? null,
                'precipitation_mm' => $current['precipitation'] ?? null,
                'condition' => self::CODES[$current['weather_code'] ?? -1] ?? 'Unknown',
                'observed_at' => $current['time'] ?? null,
                'source' => 'Open-Meteo',
                'note' => 'Informational only. Weather is not used to predict delays.',
            ],
        ];
        Cache::put($key, $out, now()->addMinutes(30));

        return $out;
    }

    private function fail(string $message): array
    {
        return ['available' => false, 'data' => null, 'message' => $message];
    }
}
