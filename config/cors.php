<?php

/**
 * CORS untuk dev lokal Vite, IP LAN, dan tunnel ngrok.
 */

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    // Origin dev server Vite (default port 5173)
    'allowed_origins' => [
        'http://localhost:5173',
        'http://127.0.0.1:5173',
    ],

    'allowed_origins_patterns' => [
        // Vite diakses lewat IP LAN (mis. buka dari HP saat tes QR di WiFi yang sama)
        '#^http://192\.168\.\d{1,3}\.\d{1,3}:5173$#',
        '#^http://10\.\d{1,3}\.\d{1,3}\.\d{1,3}:5173$#',

        // Tunnel ngrok (domain gratis berubah tiap sesi)
        '#^https://[a-z0-9-]+\.ngrok-free\.(app|dev)$#',
        '#^https://[a-z0-9-]+\.ngrok\.app$#',
        '#^https://[a-z0-9-]+\.ngrok\.io$#',
    ],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // Endpoint publik self-order tidak memakai cookie session, biarkan false
    'supports_credentials' => false,

];
