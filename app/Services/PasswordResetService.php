<?php

namespace App\Services;

use App\Contracts\OtpMailer;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PasswordResetService
{
    private function cacheKey(string $email): string
    {
        return 'password_reset_otp:'.Str::lower($email);
    }

    /**
     * @return string|null OTP returned only when expose_otp_in_response is enabled (local dev).
     */
    public function sendOtp(User $user): ?string
    {
        $ttl = (int) config('password_reset.otp_ttl_minutes', 15);
        $length = (int) config('password_reset.otp_length', 6);
        $otp = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);

        Cache::put($this->cacheKey($user->email), [
            'otp_hash' => Hash::make($otp),
            'user_id' => $user->id,
        ], now()->addMinutes($ttl));

        app(OtpMailer::class)->sendPasswordResetOtp($user, $otp);

        return $this->shouldExposeOtpInResponse() ? $otp : null;
    }

    public function resetWithOtp(string $email, string $otp, string $newPassword): User
    {
        $key = $this->cacheKey($email);
        $payload = Cache::get($key);

        if (! $payload || ! Hash::check($otp, $payload['otp_hash'])) {
            throw new \InvalidArgumentException('Invalid or expired verification code.');
        }

        $user = User::query()
            ->where('id', $payload['user_id'])
            ->where('is_active', true)
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if (! $user) {
            throw new \InvalidArgumentException('Invalid or expired verification code.');
        }

        $user->password = Hash::make($newPassword);
        $user->must_change_password = false;
        $user->save();
        $user->tokens()->delete();

        Cache::forget($key);

        return $user;
    }

    public function shouldExposeOtpInResponse(): bool
    {
        return (bool) config('password_reset.expose_otp_in_response', false);
    }
}
