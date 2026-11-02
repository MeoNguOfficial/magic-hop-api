<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [
        'https://magic-hop-api-1.onrender.com',
        'https://magic-hop.vercel.app',
    ],

    'allowed_origins_patterns' => [
        '#^http://127\.0\.0\.1(:\d+)?$#',  // Chấp nhận mọi port cục bộ từ PC App
        '#^http://localhost(:\d+)?$#',
        '#^https://localhost$#',          // Chấp nhận Capacitor Android App
    ],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
