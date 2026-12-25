<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Proxies whose X-Forwarded-* headers are trusted. The backend only listens
    | on loopback and receives requests from nginx/router.php on the same host,
    | so loopback addresses are trusted by default.
    |
    */

    'proxies' => ['127.0.0.1', '::1'],

];
