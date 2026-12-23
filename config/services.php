<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'browser_service' => [
        'base_url' => env('BROWSER_SERVICE_URL', 'http://127.0.0.1:4001'),
    ],

    'chrome' => [
        'path' => env('CHROME_PATH', 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe'),
    ],

    'google_maps' => [
        'api_key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    'unifonic' => [
        'base_url' => env('UNIFONIC_BASE_URL', 'https://api.unifonic.com'),
        'api_key' => env('UNIFONIC_API_KEY'),
        'app_sid' => env('UNIFONIC_APP_SID'),
        'sender_id' => env('UNIFONIC_SENDER_ID'),
        'send_path' => env('UNIFONIC_SEND_PATH', '/rest/Messages/Send'),
        'timeout' => (int) env('UNIFONIC_TIMEOUT', 15),
    ],

    'authentica' => [
        'api_key' => env('AUTHENTICA_API_KEY'),
        'base_url' => env('AUTHENTICA_BASE_URL', 'https://api.authentica.sa'),
        'method' => env('AUTHENTICA_METHOD', 'sms'),               // sms or whatsapp
        'daily_limit' => (int) env('AUTHENTICA_DAILY_LIMIT', 50),  // codes a day for the whole site, 0 = no limit
        'timeout' => (int) env('AUTHENTICA_TIMEOUT', 15),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
        'base_url' => env(
            'OPENAI_BASE_URL',
            'https://api.openai.com/v1'
        ),
    ],

    'moyasar' => [
        'api_key' => env('MOYASAR_API_KEY'),
        'publishable_key' => env('MOYASAR_PUBLISHABLE_KEY'),
        'base_url' => env('MOYASAR_BASE_URL', 'https://api.moyasar.com/v1'),
    ],

    'ultramsg' => [
        'instance_id' => env('ULTRAMSG_INSTANCE_ID'),
        'token' => env('ULTRAMSG_TOKEN'),
        'base_url' => env('ULTRAMSG_BASE_URL', 'https://api.ultramsg.com'),
    ],

    'fatora' => [
        'api_key' => env('FATORA_API_KEY'),
        'base_url' => env('FATORA_BASE_URL', 'https://api.fatora.io/v1'),
    ],

];

