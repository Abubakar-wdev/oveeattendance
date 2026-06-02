<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */
    'mailgun' => [
        'domain'   => env('MAILGUN_DOMAIN'),
        'secret'   => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme'   => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key'    => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | ZKTeco Biometric Device
    |--------------------------------------------------------------------------
    */
    /*
    |--------------------------------------------------------------------------
    | Brevo (transactional email for password-reset OTP)
    |--------------------------------------------------------------------------
    */
    'brevo' => [
        'api_key'      => env('BREVO_API_KEY'),
        'sender_email' => env('BREVO_SENDER_EMAIL'),
        'sender_name'  => env('BREVO_SENDER_NAME', 'Ovee Labs Attendance'),
        'template_id'  => (int) env('BREVO_TEMPLATE_ID', 0),
    ],

    'zkteco' => [
        'ip'                => env('ZK_IP', '192.168.18.201'),
        'port'              => env('ZK_PORT', 4370),
        'protocol'          => env('ZK_PROTOCOL', 'tcp'),   // tcp or udp
        'comm_key'          => env('ZK_COMM_KEY', 0),
        'timeout'           => env('ZK_TIMEOUT', 30),
        'office_start_time' => env('OFFICE_START_TIME', '09:00'),
        'office_end_time'   => env('OFFICE_END_TIME', '18:00'),
        // Wall-clock timezone used by the biometric device (punch times are local).
        'device_timezone'   => env('ZK_DEVICE_TIMEZONE', env('APP_TIMEZONE', 'Asia/Karachi')),
    ],
];