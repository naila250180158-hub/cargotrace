<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Geocoding via OpenStreetMap Nominatim (place name -> coordinates).
 * Business use: an admin adding a Location types a place name and gets
 * latitude/longitude suggested instead of looking them up by hand.
 *
 * Failure handling: timeout, HTTP error and empty result all return a normal
 * array with available=false and a message - the page never crashes.
 */
class GeocodingService
{
    /**
     * @return array{available: bool, results: list<array{label: string, latitude: float, longitude: float}>, message: ?string}
     */
    public function search(string $query): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 3) {
            return $this->fail('Type at least 3 characters.');
        }

        $key = 'geocode:'.md5(mb_strtolower($query));
        if ($cached = Cache::get($key)) {
            return $cached;
        }

        try {
            $response = Http::timeout((int) config('services.geocoding.timeout'))
                ->withHeaders(['User-Agent' => config('services.geocoding.user_agent')])
                ->acceptJson()
                ->get(config('services.geocoding.url'), ['q' => $query, 'format' => 'jsonv2', 'limit' => 5])
                ->throw();
        } catch (ConnectionException $e) {
            Log::warning('Geocoding timeout/connection error: '.$e->getMessage());

            return $this->fail('Geocoding service did not respond in time. Enter coordinates manually.');
        } catch (RequestException $e) {
            Log::warning('Geocoding HTTP error: '.$e->getMessage());

            return $this->fail('Geocoding service returned an error ('.$e->response->status().'). Enter coordinates manually.');
        }

        $rows = $response->json();
        if (! is_array($rows) || $rows === []) {
            return $this->fail('No place found for "'.$query.'".');
        }

        $results = [];
        foreach ($rows as $row) {
            if (isset($row['lat'], $row['lon'], $row['display_name'])) {
                $results[] = [
                    'label' => (string) $row['display_name'],
                    'latitude' => round((float) $row['lat'], 7),
                    'longitude' => round((float) $row['lon'], 7),
                ];
            }
        }

        if ($results === []) {
            return $this->fail('The service answered, but the data was incomplete.');
        }

        $out = ['available' => true, 'results' => $results, 'message' => null];
        Cache::put($key, $out, now()->addDay()); // only successes are cached

        return $out;
    }

    private function fail(string $message): array
    {
        return ['available' => false, 'results' => [], 'message' => $message];
    }
}
