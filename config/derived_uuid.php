<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Derived UUID secret (single-443 entrances)
    |--------------------------------------------------------------------------
    |
    | Server-side HMAC key for per-user-per-exit derived UUIDs
    | (protocol_settings.derived_code). Must match the key used by the
    | entrance sync script. Set via .env only; never commit a real value.
    | Rotating it changes every derived UUID (all users must refresh their
    | subscription in the same window as the sync script switch).
    |
    */
    'secret' => env('DERIVED_UUID_SECRET'),
];
