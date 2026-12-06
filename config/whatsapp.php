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
    | Meta app
    |--------------------------------------------------------------------------
    |
    | Your Meta app's ID, needed for resumable uploads: template media
    | headers and profile pictures.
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

];
