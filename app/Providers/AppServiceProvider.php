<?php

namespace App\Providers;

use App\Contracts\OtpMailer;
use App\Services\Otp\BravoOtpMailer;
use App\Services\Otp\LogOtpMailer;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OtpMailer::class, function () {
            return match (config('password_reset.mailer', 'log')) {
                'bravo' => new BravoOtpMailer(),
                default => new LogOtpMailer(),
            };
        });
    }

    public function boot(): void
    {
        //
    }
}
