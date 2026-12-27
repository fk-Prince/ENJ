<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    // Cookies are only shared with our own websites.
    'allowed_origins' => array_values(array_unique(array_filter([
        rtrim(env('FRONTEND_URL', 'http://localhost:3000'), '/'),
        rtrim((string) env('PORTAL_URL'), '/'),
    ]))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['Content-Disposition'],
    'max_age' => 3600,
    'supports_credentials' => true,
];
