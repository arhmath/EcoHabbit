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

    'yolo' => [
        'url'     => env('YOLO_SERVICE_URL', 'http://localhost:8001'),
        'timeout' => (int) env('YOLO_TIMEOUT', 15),
    ],

    'gemma' => [
        'api_key'    => env('GEMINI_API_KEY'),
        'model'           => env('GEMMA_MODEL', 'gemma-4-31b-it'),
        'fallback_models' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('GEMMA_FALLBACK_MODELS', ''))
        ))),
        'base_url'   => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout'    => (int) env('GEMMA_TIMEOUT', 20),
        'mock_allow' => (bool) env('VISION_MOCK_ALLOW', false),
    ],

];
