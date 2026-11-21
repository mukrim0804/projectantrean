<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Barbershop Operational Schedule Configuration
    |--------------------------------------------------------------------------
    */
    'timezone' => env('BOOKING_TIMEZONE', 'Asia/Jakarta'),
    'timezone_label' => env('BOOKING_TIMEZONE_LABEL', 'WIB'),

    // Operational hourly slots (10:00 - 17:00)
    'operational_slots' => [
        '10:00',
        '11:00',
        '12:00',
        '13:00',
        '14:00',
        '15:00',
        '16:00',
        '17:00',
    ],

    // Default auto-filled guest name so HR can test in under 40 seconds without typing
    'default_customer_name' => 'Guest HR',

    // Cutoff hour:minute on "today" after which default demo date shifts to tomorrow
    // so slot 14:00 is always available for the 40-second HR test scenario 24/7
    'default_date_cutoff' => '13:45',

    /*
    |--------------------------------------------------------------------------
    | Zero-Auth Sandbox Anti-Spam & Resource Protection
    |--------------------------------------------------------------------------
    | Protects the public portfolio database from automated bot loops (Python,
    | cURL, scrapers) while staying completely frictionless for real HR tests.
    */
    'rate_limits' => [
        'create_per_minute' => (int) env('BOOKING_LIMIT_CREATE_PER_MIN', 30),
        'create_per_hour' => (int) env('BOOKING_LIMIT_CREATE_PER_HOUR', 150),
        'cancel_per_minute' => (int) env('BOOKING_LIMIT_CANCEL_PER_MIN', 20),
        'reset_per_minute' => (int) env('BOOKING_LIMIT_RESET_PER_MIN', 5),
        'reset_per_hour' => (int) env('BOOKING_LIMIT_RESET_PER_HOUR', 25),
        'state_per_minute' => (int) env('BOOKING_LIMIT_STATE_PER_MIN', 60),
        'api_write_per_minute' => (int) env('BOOKING_LIMIT_API_WRITE_PER_MIN', 20),
    ],

    // Minimum seconds between consecutive Reset Demo clicks on the same sandbox
    'reset_cooldown_seconds' => (int) env('BOOKING_RESET_COOLDOWN_SECONDS', 5),

    // Max distinct sandboxes a single IP can auto-seed within 30 minutes
    'max_new_sandboxes_per_ip' => (int) env('BOOKING_MAX_SANDBOXES_PER_IP', 3),
    'ip_sandbox_window_minutes' => (int) env('BOOKING_IP_SANDBOX_WINDOW_MIN', 30),

    // Max total booking rows allowed inside a single sandbox before requiring Reset Demo
    'max_bookings_per_sandbox' => (int) env('BOOKING_MAX_ROWS_PER_SANDBOX', 40),

    // Automatic DB self-cleaning bounds (opportunistic prune + artisan command)
    'sandbox_ttl_hours' => (int) env('BOOKING_SANDBOX_TTL_HOURS', 24),
    'max_active_sandboxes' => (int) env('BOOKING_MAX_ACTIVE_SANDBOXES', 60),

    // Only honor arbitrary X-Sandbox-Token headers outside production (or when explicitly enabled)
    'allow_header_token' => (bool) env('BOOKING_ALLOW_HEADER_TOKEN', false),
];
