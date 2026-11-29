<?php

/*
| Cross-origin access to the API. The website at APP_URL is same-origin; this
| list adds the Vite dev server and the Capacitor web views
| (iOS capacitor://localhost, Android https://localhost). Set APP_ORIGINS in .env.
*/

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'APP_ORIGINS',
        'http://localhost:8100,http://localhost:5173,capacitor://localhost,https://localhost,http://localhost',
    ))))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['Content-Language', 'Retry-After'],
    'max_age' => 600,
    'supports_credentials' => true,
];
