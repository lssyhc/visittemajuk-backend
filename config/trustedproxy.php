<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated IP addresses or CIDR ranges whose X-Forwarded-* headers
    | are trusted. Leave empty to trust no proxy. "*" trusts every caller, so
    | use it only when the app port is reachable solely through the proxy.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
