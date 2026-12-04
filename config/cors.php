<?php

/*
 * Cross-Origin Resource Sharing for the JSON APIs.
 *
 * Single-folder setup: the React interface (frontend/, built into public/) is served by this same Laravel app, so it
 * calls /api/v1/* from the SAME origin and CORS does not apply. The list below only matters when the interface is
 * hosted on another domain: only the origins in CORS_ALLOWED_ORIGINS (comma-separated) may call the API; the
 * framework default allowed every origin ("*"). The legacy Blade pages (/legacy) also use the same origin.
 * No cookies are used by /api/v1 (stateless), hence supports_credentials = false.
 */
$origins = array_values(array_filter(array_map('trim', explode(',', (string) env(
    'CORS_ALLOWED_ORIGINS',
    'http://localhost:8080,http://127.0.0.1:8080,http://localhost:5173,http://127.0.0.1:5173,http://localhost:3000',
)))));

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'OPTIONS'],

    'allowed_origins' => $origins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Accept-Language', 'Content-Type', 'X-Requested-With'],

    // Lets the client read the language actually served (Amazigh → French fallback notice).
    'exposed_headers' => ['Content-Language', 'X-Locale-Fallback', 'Retry-After'],

    'max_age' => 3600,

    'supports_credentials' => false,

];
