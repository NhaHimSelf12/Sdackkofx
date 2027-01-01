<?php

return [

    'google' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect'      => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    'imgbb' => [
        'key' => env('IMGBB_API_KEY', ''),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN', ''),
        'chat_id'   => env('TELEGRAM_CHAT_ID', ''),
    ],

    'gemini' => [
        'key'              => env('GEMINI_API_KEY', ''),
        'model'            => env('GEMINI_MODEL', 'gemini-4-neon'),
        'vision_model'     => env('GEMINI_VISION_MODEL', 'gemini-4-neon'),
        'chat_model'       => env('GEMINI_CHAT_MODEL', 'gemini-3-flash-preview'),
        'vision_fallbacks' => [
            'gemini-3-flash-preview',
            'gemini-3.5-flash',
            'gemini-3.8-flash',
            'gemini-3.5-flash-lite',
            'gemini-flash-lite-latest',
        ],
    ],

    'cron' => [
        'secret' => env('CRON_SECRET', ''),
    ],

];
