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

    'skysms' => [
        'base_url' => env('SKYSMS_BASE_URL', 'https://skysms.skyio.site/api/v1'),
        'api_key' => env('SKYSMS_API_KEY'),
        // When true, reminders are marked SENT without calling the gateway (no API credits used).
        'simulate' => (bool) env('SMS_SIMULATE', false),
        // Philippine time (HH:MM) when sms:send-due sends the reminders that fall due that day.
        'daily_reminder_time' => env('SMS_DAILY_REMINDER_TIME', '08:00'),
    ],

];
