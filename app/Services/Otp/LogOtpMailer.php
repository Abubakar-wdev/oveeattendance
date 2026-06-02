<?php

namespace App\Services\Otp;

use App\Contracts\OtpMailer;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Development / fallback mailer — logs OTP until Bravo email integration is wired.
 */
class LogOtpMailer implements OtpMailer
{
    public function sendPasswordResetOtp(User $user, string $otp): void
    {
        Log::info('Password reset OTP (email not configured — Bravo integration pending)', [
            'email' => $user->email,
            'name' => $user->name,
            'otp' => $otp,
            'expires_minutes' => config('password_reset.otp_ttl_minutes', 15),
        ]);
    }
}
