<?php

// Only what differs from the package defaults, which are merged in. Nothing is sent without a DSN.
return [
    'dsn' => env('SENTRY_LARAVEL_DSN'),

    // The deployed image tag, set by compose.prod.yaml.
    'release' => env('SENTRY_RELEASE'),

    'send_default_pii' => false,

    // Forms here carry passwords, sign-in codes and support messages.
    'max_request_body_size' => 'none',

    // Performance tracing is off until a rate such as 0.1 is set, because it counts against the Sentry quota.
    'traces_sample_rate' => env('SENTRY_TRACES_SAMPLE_RATE') === null ? null : (float) env('SENTRY_TRACES_SAMPLE_RATE'),
];
