<?php

// Browsers refuse passkeys on IP addresses, so local development uses http://localhost instead.
$webauthnUrl = str_replace('//127.0.0.1', '//localhost', (string) env('APP_URL', 'http://localhost:8000'));

return [
    'branding' => [
        'name' => env('APP_NAME', 'vibekit'),
        'tagline' => 'Production-ready Laravel 12 starter',
        'theme' => [
            'primary_color' => '#18181b',
            'accent_color' => '#2563eb',
        ],
        'logos' => [
            'light_url' => '/logo.svg',
            'dark_url' => '/logo.svg',
        ],
        'favicon_url' => '/favicon.ico',
    ],

    'otp_verifier_key' => env('OTP_VERIFIER_KEY'),
    'demo_mode' => (bool) env('DEMO_MODE', false),

    'webauthn' => [
        'rp_id' => env('WEBAUTHN_RP_ID', parse_url($webauthnUrl, PHP_URL_HOST) ?: 'localhost'),
        'rp_name' => env('WEBAUTHN_RP_NAME', env('APP_NAME', 'vibekit')),
        'origins' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('WEBAUTHN_ORIGINS', $webauthnUrl)),
        ))),
    ],

    // "clamav" scans uploads with clamd; "none" performs integrity and type checks only.
    'malware_scan' => [
        'driver' => env('MALWARE_SCAN_DRIVER', 'none'),
        'host' => env('CLAMAV_HOST', 'clamav'),
        'port' => (int) env('CLAMAV_PORT', 3310),
    ],

    'api' => [
        'default_per_page' => 50,
        'max_per_page' => 100,
    ],
];
