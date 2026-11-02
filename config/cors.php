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
        '#^http://127\.0\.0\.1(:\d+)?$#',                      // PC App / Localhost IP
        '#^https?://localhost(:\d+)?$#',                      // Localhost HTTP & HTTPS mọi port
        '#^capacitor://localhost$#',                          // Scheme Capacitor Native (iOS mặc định)
        '#^ionic://localhost$#',                              // Scheme Ionic cũ / custom
        '#^http://(192\.168|10|172\.(1[6-9]|2\d|3[01]))\.\d+\.\d+(:\d+)?$#', // Test thiết bị thật qua LAN Wi-Fi
        '#^https://magic-hop[a-zA-Z0-9-]*\.vercel\.app$#',    // Vercel Preview branches
    ],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
