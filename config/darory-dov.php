<?php

return [

    /*
    |--------------------------------------------------------------------------
    | API key
    |--------------------------------------------------------------------------
    |
    | Create it in the DOV dashboard under Security & API. Keep it on the server.
    |
    */

    'api_key' => env('DOV_API_KEY'),

    'base_url' => env('DOV_BASE_URL', 'https://dov.darory.com/api/v1'),

    /*
    |--------------------------------------------------------------------------
    | Origin
    |--------------------------------------------------------------------------
    |
    | Sent with every request. When your DOV account has an Allowed Domains list,
    | uploads are refused unless this domain is on it.
    |
    */

    'origin' => env('DOV_ORIGIN', env('APP_URL')),

    // Seconds to wait for a response. Keep it short: the player link is usually requested during a page view.
    'timeout' => (float) env('DOV_TIMEOUT', 10),

    // Seconds to wait for each upload request. The last one is slow: DOV assembles the file then.
    'upload_timeout' => (float) env('DOV_UPLOAD_TIMEOUT', 120),

    // Turn off only for a local DOV with a self-signed certificate.
    'verify_ssl' => (bool) env('DOV_VERIFY_SSL', true),

    /*
    |--------------------------------------------------------------------------
    | Webhook
    |--------------------------------------------------------------------------
    |
    | The package adds a POST route that fires VideoUploaded, VideoReady and
    | VideoFailed (in Darory\Dov\Laravel\Events). Run "php artisan darory-dov:check"
    | to print its URL, save it in the DOV dashboard, and copy the secret shown there.
    | Without the secret every webhook is refused.
    |
    */

    'webhook' => [
        'enabled' => (bool) env('DOV_WEBHOOK_ENABLED', true),
        'path' => env('DOV_WEBHOOK_PATH', 'darory-dov/webhook'),
        'secret' => env('DOV_WEBHOOK_SECRET'),
        'middleware' => [],
    ],

];
