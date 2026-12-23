<?php

use Laravel\Socialite\Two\GithubProvider;
use Laravel\Socialite\Two\GoogleProvider;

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

    'demo' => [
        // Shows the demo buttons on a public site. Anyone can use them, and the demo admin has full access. demo:reset undoes changes daily.
        'public_login' => (bool) env('PUBLIC_DEMO_LOGIN', false),
        // Shown at the top of every page until an admin changes the announcement.
        'announcement' => env('PUBLIC_DEMO_LOGIN', false)
            ? env('DEMO_ANNOUNCEMENT', 'This is a live demo. Anyone can change it, and changes are reset every 24 hours. Please don\'t enter personal details.')
            : null,
        'user_email' => env('DEMO_USER_EMAIL', 'demo.user@vibekit.local'),
        'admin_email' => env('DEMO_ADMIN_EMAIL', 'demo.admin@vibekit.local'),
        'password' => env('DEMO_USER_PASSWORD', 'password'),
    ],

    'oauth' => [
        'providers' => [
            'google' => GoogleProvider::class,
            'github' => GithubProvider::class,
        ],
    ],

    'uploads' => [
        'disk' => env('UPLOADS_DISK', 'local'),
    ],

    'webhooks' => [
        'max_attempts' => (int) env('WEBHOOK_MAX_ATTEMPTS', 5),
        'events' => [
            'ticket.created',
            'ticket.replied',
            'ticket.closed',
            'referral.qualified',
            'referral.rewarded',
        ],
    ],

    'ai' => [
        'daily_user_cap' => (int) env('AI_DAILY_USER_CAP', 50_000),
        'daily_global_cap' => (int) env('AI_DAILY_GLOBAL_CAP', 1_000_000),
        'max_input_chars' => (int) env('AI_MAX_INPUT_CHARS', 8_000),
        'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 1_024),
        'max_history_exchanges' => (int) env('AI_MAX_HISTORY_EXCHANGES', 6),
        'rag' => [
            'chunk_words' => (int) env('KB_CHUNK_WORDS', 300),
            'overlap_words' => (int) env('KB_OVERLAP_WORDS', 45),
        ],
    ],

    'privacy' => [
        'deletion_grace_days' => (int) env('PRIVACY_DELETION_GRACE_DAYS', 14),
        'export_cooldown_hours' => (int) env('PRIVACY_EXPORT_COOLDOWN_HOURS', 24),
    ],

    'auth' => [
        'sudo_ttl_minutes' => (int) env('SUDO_TTL_MINUTES', 10),
        'impersonation_ttl_minutes' => (int) env('IMPERSONATION_TTL_MINUTES', 15),
    ],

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
        'default_per_page' => (int) env('API_DEFAULT_PER_PAGE', 50),
        'list_per_page' => (int) env('API_LIST_PER_PAGE', 20),
        'max_per_page' => (int) env('API_MAX_PER_PAGE', 100),
    ],

    // Limits behind the alerts that "php artisan ops:check" raises every five minutes.
    'ops' => [
        // Log channel for alerts, such as "slack". Empty uses the default channel.
        'alert_channel' => env('OPS_ALERT_CHANNEL'),
        'repeat_minutes' => (int) env('OPS_ALERT_REPEAT_MINUTES', 60),
        'worker_silent_minutes' => (int) env('OPS_WORKER_SILENT_MINUTES', 10),
        'queue_size' => (int) env('OPS_QUEUE_SIZE', 500),
        'failed_jobs_per_hour' => (int) env('OPS_FAILED_JOBS_PER_HOUR', 5),
        'ai_errors_per_hour' => (int) env('OPS_AI_ERRORS_PER_HOUR', 20),
        'failed_sign_ins_per_hour' => (int) env('OPS_FAILED_SIGN_INS_PER_HOUR', 200),
    ],
];
