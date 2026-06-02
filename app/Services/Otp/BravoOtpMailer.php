<?php

namespace App\Services\Otp;

use App\Contracts\OtpMailer;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class BravoOtpMailer implements OtpMailer
{
    private const API_URL = 'https://api.brevo.com/v3/smtp/email';

    public function sendPasswordResetOtp(User $user, string $otp): void
    {
        $apiKey = config('services.brevo.api_key');
        $senderEmail = config('services.brevo.sender_email');
        $senderName = config('services.brevo.sender_name');
        $templateId = (int) config('services.brevo.template_id', 0);
        $ttl = (int) config('password_reset.otp_ttl_minutes', 15);

        if (! $apiKey) {
            throw new RuntimeException('BREVO_API_KEY is missing in .env');
        }

        if (! $senderEmail) {
            throw new RuntimeException('BREVO_SENDER_EMAIL is missing in .env');
        }

        $payload = [
            'sender' => [
                'name' => $senderName,
                'email' => $senderEmail,
            ],
            'to' => [
                [
                    'email' => $user->email,
                    'name' => $user->name,
                ],
            ],
        ];

        if ($templateId > 0) {
            $payload['templateId'] = $templateId;
            $payload['params'] = [
                'OTP' => $otp,
                'NAME' => $user->name,
                'MINUTES' => (string) $ttl,
            ];
        } else {
            $payload['subject'] = 'Your password reset code — Ovee Labs Attendance';
            $payload['htmlContent'] = $this->buildHtmlContent($user->name, $otp, $ttl);
            $payload['textContent'] = $this->buildTextContent($user->name, $otp, $ttl);
        }

        $response = Http::withHeaders([
            'api-key' => $apiKey,
            'accept' => 'application/json',
            'content-type' => 'application/json',
        ])->timeout(30)->post(self::API_URL, $payload);

        if (! $response->successful()) {
            $message = $response->json('message') ?? $response->body();

            Log::error('Brevo OTP send failed', [
                'to' => $user->email,
                'status' => $response->status(),
                'body' => $message,
            ]);

            throw new RuntimeException('Brevo failed to send OTP email: '.$message);
        }

        Log::info('Brevo OTP email accepted', [
            'to' => $user->email,
            'message_id' => $response->json('messageId'),
            'sender' => $senderEmail,
        ]);
    }

    private function buildTextContent(string $name, string $otp, int $ttlMinutes): string
    {
        return "Hello {$name},\n\n"
            ."Your password reset code for Ovee Labs Attendance is: {$otp}\n\n"
            ."This code expires in {$ttlMinutes} minutes. If you did not request a reset, ignore this email.\n\n"
            .'— Ovee Labs Attendance';
    }

    private function buildHtmlContent(string $name, string $otp, int $ttlMinutes): string
    {
        $safeName = e($name);
        $safeOtp = e($otp);

        return <<<HTML
<p>Hello {$safeName},</p>
<p>Use this verification code to reset your password for the Ovee Labs Attendance system:</p>
<p style="font-size:28px;font-weight:bold;letter-spacing:4px;">{$safeOtp}</p>
<p>This code expires in {$ttlMinutes} minutes. If you did not request a reset, you can ignore this email.</p>
<p>— Ovee Labs Attendance</p>
HTML;
    }
}
