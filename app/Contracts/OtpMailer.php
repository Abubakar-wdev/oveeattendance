<?php

namespace App\Contracts;

use App\Models\User;

interface OtpMailer
{
    /**
     * Send a one-time password to the user's email for password reset.
     */
    public function sendPasswordResetOtp(User $user, string $otp): void;
}
