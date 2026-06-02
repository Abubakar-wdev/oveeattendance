<?php

/**
 * Quick Brevo OTP test: php scripts/test-brevo-otp.php your@email.com
 */

require __DIR__.'/../vendor/autoload.php';

$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$email = $argv[1] ?? null;

if (! $email) {
    echo "Usage: php scripts/test-brevo-otp.php <user-email>\n";
    echo "Active users:\n";
    foreach (App\Models\User::where('is_active', true)->orderBy('email')->get(['email', 'name']) as $u) {
        echo "  - {$u->email} ({$u->name})\n";
    }
    exit(1);
}

$user = App\Models\User::where('email', $email)->where('is_active', true)->first();

if (! $user) {
    echo "No active user found with email: {$email}\n";
    echo "Forgot-password will NOT send mail for unknown emails (by design).\n";
    exit(1);
}

try {
    $otp = app(App\Services\PasswordResetService::class)->sendOtp($user);
    echo "Brevo accepted the send for {$user->email}\n";
    if ($otp) {
        echo "DEBUG OTP (expose mode): {$otp}\n";
    }
    echo "Check inbox/spam. Verify sender in Brevo: ".config('services.brevo.sender_email')."\n";
} catch (Throwable $e) {
    echo "FAILED: ".$e->getMessage()."\n";
    exit(1);
}
