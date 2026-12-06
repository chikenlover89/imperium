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

    // Android "IP Webcam" app pointed at a round dial thermometer
    'gauge_camera' => [
        'url'          => env('GAUGE_CAMERA_URL', 'http://192.168.8.83:8081'),
        'name'         => env('GAUGE_CAMERA_NAME', 'Boiler Gauge'),
        'settle_secs'  => 3,    // wait after torch + focus before taking the shot
        'min_contrast' => 15,   // below this the needle wasn't clearly found (dark, glare, camera moved)

        // A change bigger than max_jump (°C) since a reading less than jump_window_mins old
        // is re-checked with a second shot; it's stored only if both shots agree within confirm_tolerance.
        'max_jump'           => 10,
        'jump_window_mins'   => 15,
        'confirm_delay_secs' => 5,
        'confirm_tolerance'  => 3,

        // Pixel coordinates in the camera's full-resolution shot (1920x1080).
        // Run `php artisan gauge:read` and check storage/app/private/gauge/latest.jpg after moving the camera.
        'calibration' => [
            'center'    => [955, 931],  // needle pivot
            'min_point' => [915, 962],  // 0 mark
            'max_point' => [991, 965],  // 120 mark
            'min_value' => 0.0,
            'max_value' => 120.0,
            'clockwise' => true,
            'r_inner'   => 0.40,        // skip the hub and the needle's tail
            'r_outer'   => 0.95,        // skip tick marks / numbers
            'needle'    => 'dark',      // 'dark' or 'red'
            'step_deg'  => 0.5,
            'decimals'  => 1,
        ],
    ],

];
