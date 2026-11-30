<?php

/*
| CargoTrace business parameters. Every group gets a different scenario
| (route, delay threshold, main exception, KPI): change them in .env,
| not in code, so the rule can be adjusted live during the interview.
*/
return [

    'group' => [
        'name' => env('CARGO_GROUP_NAME', 'Group A'),
        'route' => env('CARGO_GROUP_ROUTE', 'Southeast Asia → Europe'),
        'main_exception' => env('CARGO_GROUP_MAIN_EXCEPTION', 'CUSTOMS_HOLD'),
        'kpi' => env('CARGO_GROUP_KPI', 'on_time_delivery_rate'),
    ],

    // Delay severity (hours late compared with the expected arrival):
    //   0                      -> on time
    //   > 0   and <= low_max   -> LOW
    //   > low_max and <= high  -> MEDIUM
    //   > high                 -> HIGH
    'delay' => [
        'low_max_hours' => (float) env('CARGO_DELAY_LOW_MAX_HOURS', 6),
        'high_threshold_hours' => (float) env('CARGO_DELAY_HIGH_THRESHOLD_HOURS', 12),
    ],

    // An event may not be dated further in the future than this.
    'event_clock_skew_minutes' => (int) env('CARGO_EVENT_CLOCK_SKEW_MINUTES', 5),

    // In-app notifications are always on; e-mail is an advanced option.
    'email_notifications' => (bool) env('CARGO_EMAIL_NOTIFICATIONS', false),
];
