<?php

declare(strict_types=1);

use KeruStudio\WhatsAppCloudApi\WhatsApp;

return [

    /*
    |--------------------------------------------------------------------------
    | Default connection
    |--------------------------------------------------------------------------
    |
    | The connection the WhatsApp facade and injected clients use, unless
    | another is chosen with WhatsApp::connection('name').
    |
    */

    'default' => env('WHATSAPP_CONNECTION', 'main'),

    /*
    |--------------------------------------------------------------------------
    | Connections
    |--------------------------------------------------------------------------
    |
    | One connection per business phone number you send from. The business
    | account ID is needed for templates, flows and the account's phone
    | numbers. A connection may also set any of the shared settings below,
    | such as its own app_id or api_version.
    |
    */

    'connections' => [

        'main' => [
            'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
            'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
            'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Partner client
    |--------------------------------------------------------------------------
    |
    | For Tech Providers and Solution Partners: a system user token and your
    | business portfolio's ID. The partner client also uses the Meta app ID
    | below and the webhook's app secret, for Embedded Signup.
    |
    */

    'partner' => [
        'access_token' => env('WHATSAPP_PARTNER_ACCESS_TOKEN'),
        'business_id' => env('WHATSAPP_PARTNER_BUSINESS_ID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Meta app
    |--------------------------------------------------------------------------
    |
    | Your Meta app's ID, needed for resumable uploads (template media
    | headers and profile pictures) and by the partner client.
    |
    */

    'app_id' => env('WHATSAPP_APP_ID'),

    /*
    |--------------------------------------------------------------------------
    | Graph API version
    |--------------------------------------------------------------------------
    |
    | The version every request uses, in the form v27.0.
    |
    */

    'api_version' => env('WHATSAPP_API_VERSION', WhatsApp::DEFAULT_API_VERSION),

    /*
    |--------------------------------------------------------------------------
    | HTTP
    |--------------------------------------------------------------------------
    |
    | Timeouts in seconds for requests to the Graph API.
    |
    */

    'http' => [
        'timeout' => (float) env('WHATSAPP_HTTP_TIMEOUT', 30),
        'connect_timeout' => (float) env('WHATSAPP_HTTP_CONNECT_TIMEOUT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook
    |--------------------------------------------------------------------------
    |
    | Register the endpoint with Route::whatsappWebhook() and give Meta the same
    | verify token. Requests are checked against your Meta app's secret; while
    | rotating it, list the old secrets as a comma separated value.
    |
    | Each update is handled by a queued job after Meta gets its 200. Set the
    | queue connection to "sync" to handle updates within the request. Meta may
    | send an update more than once, so handled updates are remembered in the
    | cache for 7 days, as long as Meta keeps retrying.
    |
    */

    'webhook' => [
        'verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),

        'app_secret' => env('WHATSAPP_APP_SECRET'),

        'previous_app_secrets' => array_values(array_filter(
            array_map(trim(...), explode(',', (string) env('WHATSAPP_PREVIOUS_APP_SECRETS', ''))),
            static fn (string $secret): bool => $secret !== '',
        )),

        'routes' => base_path('routes/whatsapp.php'),

        'queue' => [
            'connection' => env('WHATSAPP_WEBHOOK_QUEUE_CONNECTION'),
            'name' => env('WHATSAPP_WEBHOOK_QUEUE'),
        ],

        'cache' => [
            'store' => env('WHATSAPP_WEBHOOK_CACHE_STORE'),
            'ttl' => 60 * 60 * 24 * 7,
        ],
    ],

];
