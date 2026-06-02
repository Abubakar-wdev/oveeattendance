<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment('Keep shipping.');
})->purpose('Display an inspiring message');

// Realtime punches are handled by: php artisan attendance:listen (see run_backend.sh daemon)
// Hourly backup: pull today's logs from device memory if any were stored there
Schedule::command('attendance:sync')
    ->hourly()
    ->withoutOverlapping();

// Mark absent daily at 11:59 PM
Schedule::command('attendance:mark-absent')
    ->dailyAt('23:59')
    ->withoutOverlapping();
