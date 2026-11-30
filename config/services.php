<?php

return [

    'postmark' => ['key' => env('POSTMARK_API_KEY')],

    'resend' => ['key' => env('RESEND_API_KEY')],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Geocoding: OpenStreetMap Nominatim (no key; usage policy: identify the app
    // with a User-Agent, max 1 request/second, cache results).
    'geocoding' => [
        'url' => env('GEOCODING_URL', 'https://nominatim.openstreetmap.org/search'),
        'user_agent' => env('GEOCODING_USER_AGENT', 'CargoTrace-Student-Project/1.0 (set GEOCODING_USER_AGENT in .env)'),
        'timeout' => (int) env('GEOCODING_TIMEOUT', 5),
    ],

    // Weather: Open-Meteo (free; the key is optional and only for commercial plans).
    'rates' => [
        'url' => env('RATES_API_URL', 'https://api.frankfurter.app/latest'),
        'timeout' => 5,
    ],

    'weather' => [
        'url' => env('WEATHER_URL', 'https://api.open-meteo.com/v1/forecast'),
        'api_key' => env('WEATHER_API_KEY'),
        'timeout' => (int) env('WEATHER_TIMEOUT', 5),
    ],

];
