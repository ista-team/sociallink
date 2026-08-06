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
'n8n' => [
    'base_url'       => env('N8N_BASE_URL', 'https://youssfiayman.app.n8n.cloud'),
    'strategy_url'   => env('N8N_CONTENT_STRATEGY_WEBHOOK_URL'),
    'brand_url'      => env('N8N_BRAND_PROFILE_WEBHOOK_URL'),
    'content_url'    => env('N8N_GENERATE_CONTENT_WEBHOOK_URL'),
    'improve_url'    => env('N8N_IMPROVE_WEBHOOK_URL', env('N8N_IMPROVE_CONTENT_WEBHOOK_URL')),
    'image_url'      => env('N8N_GENERATE_IMAGE_WEBHOOK_URL'),
    'publish_url'    => env('N8N_PUBLISH_POST_WEBHOOK_URL'),
    'auth_header'    => env('N8N_WEBHOOK_AUTH_HEADER_NAME', 'X-SocialLink-Secret'),
    'auth_value'     => env('N8N_WEBHOOK_AUTH_HEADER_VALUE'),
    'webhook_secret' => env('N8N_WEBHOOK_SECRET'),
],
'facebook' => [
    'client_id' => env('FACEBOOK_CLIENT_ID'),
    'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
    'redirect' => env('FACEBOOK_REDIRECT_URI'),
],

'instagram' => [
    'client_id' => env('INSTAGRAM_CLIENT_ID'),
    'client_secret' => env('INSTAGRAM_CLIENT_SECRET'),
    'redirect' => env('INSTAGRAM_REDIRECT_URI'),
],

'frontend' => [
    'url' => env('FRONTEND_URL', 'http://localhost:5173'),
],

];