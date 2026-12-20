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

    /*
    | Gemini API (Google): AI guidance for F15 (soil), later F16 and F17. Used only by App\Services\GeminiClient.
    | The key stays on the server: it is read from .env and is never sent to the browser or written to logs.
    | "api_revision" is the Api-Revision header from Google's Interactions API examples.
    */
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'api_revision' => env('GEMINI_API_REVISION', '2026-05-20'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 20),             // seconds for the whole request
        'connect_timeout' => (int) env('GEMINI_CONNECT_TIMEOUT', 5),
        'max_output_tokens' => (int) env('GEMINI_MAX_OUTPUT_TOKENS', 4096),
    ],

    /*
    | F12 market distance. Both are free OpenStreetMap services used from the server, never from the browser.
    | The visitor's location is rounded to about 100 m before it is sent, and it is never stored.
    | - OSRM: road distance and driving time on clear roads (its demo server; heavy use needs our own server).
    | - Nominatim: typed place search. Its policy: at most 1 search per second, an identifying User-Agent,
    |   cache the results, no search-as-you-type.
    */
    'osrm' => [
        'base_url' => env('OSRM_BASE_URL', 'https://router.project-osrm.org'),
        'timeout' => (int) env('OSRM_TIMEOUT', 8),
    ],

    'nominatim' => [
        'base_url' => env('NOMINATIM_BASE_URL', 'https://nominatim.openstreetmap.org'),
        'user_agent' => env('NOMINATIM_USER_AGENT', 'KrishiBondhu/1.0 (CSE470 student project, BRAC University)'),
        'timeout' => (int) env('NOMINATIM_TIMEOUT', 8),
    ],

    /*
    | F26 online payments: SSLCommerz, TEST environment only. Used only by App\Services\SslCommerzClient.
    | The address is fixed on purpose: no setting can switch this project to real payments.
    | With no test store in .env, the order page does not offer online payment.
    */
    'sslcommerz' => [
        'store_id' => env('SSLCOMMERZ_STORE_ID'),
        'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
        'base_url' => 'https://sandbox.sslcommerz.com',
        'timeout' => 20,
        'connect_timeout' => 5,
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
