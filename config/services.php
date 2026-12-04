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

    // dropshop-core: каталог, откуда сайт берёт товары своих категорий и куда шлёт заказы.
    // CORE_CATEGORY_IDS=752,759 — несколько категорий через запятую; старое CORE_CATEGORY_ID тоже работает.
    'core' => [
        'url' => env('CORE_URL'),
        'key' => env('CORE_API_KEY'),
        'category_ids' => array_values(array_filter(array_map('trim',
            explode(',', (string) env('CORE_CATEGORY_IDS', env('CORE_CATEGORY_ID', '')))))),
    ],

    // Подсказки адреса на оформлении заказа. Ключ необязателен: API отвечает и без него.
    'nova_poshta' => [
        'key' => env('NOVA_POSHTA_API_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
