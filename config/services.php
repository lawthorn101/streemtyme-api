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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
    ],

    'tmdb' => [
        'base_url' => env('TMDB_BASE_URL', 'https://api.themoviedb.org/3'),
        'image_base_url' => env('TMDB_IMAGE_BASE_URL', 'https://image.tmdb.org/t/p'),
        'read_access_token' => env('TMDB_READ_ACCESS_TOKEN'),
        // How long a cached title is considered fresh before we re-fetch it from TMDB.
        'stale_after_days' => env('TMDB_STALE_AFTER_DAYS', 7),
    ],

    'omdb' => [
        'base_url' => env('OMDB_BASE_URL', 'http://www.omdbapi.com'),
        'key' => env('OMDB_API_KEY'),
        // How long cached IMDb/RT/Metascore ratings are considered fresh before refetching.
        'stale_after_days' => env('OMDB_STALE_AFTER_DAYS', 7),
    ],

];
