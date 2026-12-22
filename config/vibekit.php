<?php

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

    'api' => [
        'default_per_page' => 50,
        'max_per_page' => 100,
    ],
];
