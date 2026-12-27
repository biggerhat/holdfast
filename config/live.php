<?php

return [
    /*
    | The real-time game server (`php artisan live:serve`), a spike. The web app signs a short-lived token with the app key and the
    | browser opens a websocket to the port below (or to `url`, when a proxy puts it behind the site's own host and TLS).
    */
    'host' => env('LIVE_HOST', '0.0.0.0'),
    'port' => (int) env('LIVE_PORT', 8090),
    'url' => env('LIVE_URL') ?: null, // an empty LIVE_URL= (as in .env.example) means "not set", not a websocket address
    'enabled' => (bool) env('LIVE_ENABLED', true),
];
