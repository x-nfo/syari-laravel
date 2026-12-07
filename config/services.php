<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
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

    'brevo' => [
        'key' => env('BREVO_API_KEY'),
    ],

    'rajaongkir' => [
        'api_key' => env('RAJAONGKIR_API_KEY'),
        'origin_id' => (int) env('RAJAONGKIR_ORIGIN_ID', 6186),
        'couriers' => explode(',', (string) env('RAJAONGKIR_COURIERS', 'jne,jnt,sicepat,pos,tiki,anteraja,ninja,lion,idexpress')),
    ],

    'whatsapp' => [
        'enabled' => (bool) env('WHATSAPP_NOTIFICATIONS_ENABLED', false),
        'endpoint' => env('WHATSAPP_API_URL', 'https://api.fonnte.com/send'),
        'token' => env('WHATSAPP_API_TOKEN'),
        'admin_phone' => env('ADMIN_WHATSAPP_NUMBER'),
    ],

    'karima' => [
        'preview_token' => env('STOREFRONT_PREVIEW_TOKEN'),
        'admin_email' => env('ADMIN_EMAIL', 'info@karimasyari.com'),
        'bank_name' => env('BANK_TRANSFER_NAME', 'Bank Syariah Indonesia (BSI)'),
        'bank_account_number' => env('BANK_TRANSFER_ACCOUNT_NUMBER', '7106130177'),
        'bank_account_holder' => env('BANK_TRANSFER_ACCOUNT_HOLDER', 'Karina Purbasari'),
    ],

];
