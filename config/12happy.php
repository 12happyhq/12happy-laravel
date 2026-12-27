<?php

return [

    // An API key from https://app.12hpy.com/apikeys. Not needed for `php artisan 12happy:check`.
    'key' => env('TWELVEHAPPY_API_KEY'),

    // The address to check and watch. Empty means APP_URL.
    'url' => env('TWELVEHAPPY_URL'),

    // Pause this site's monitors on `php artisan down`, and resume them on `php artisan up`.
    'pause_when_down' => env('TWELVEHAPPY_PAUSE_WHEN_DOWN', true),

    // Pause exactly these monitors (their ids). Empty means every monitor on the host above.
    'monitors' => array_values(array_filter(explode(',', (string) env('TWELVEHAPPY_MONITORS', '')))),

];
