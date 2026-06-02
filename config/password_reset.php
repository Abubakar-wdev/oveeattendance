<?php

return [
    /*
    |--------------------------------------------------------------------------
    | OTP mailer driver: log (development) | bravo (future integration)
    |--------------------------------------------------------------------------
    */
    'mailer' => env('OTP_MAILER', 'log'),

    'otp_length' => (int) env('PASSWORD_RESET_OTP_LENGTH', 6),

    'otp_ttl_minutes' => (int) env('PASSWORD_RESET_OTP_TTL_MINUTES', 15),

    /*
    | Only for local testing without email — never enable in production.
    */
    'expose_otp_in_response' => env('PASSWORD_RESET_EXPOSE_OTP', false),
];
