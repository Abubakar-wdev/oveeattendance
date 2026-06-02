<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Services\AttendanceCalculationService;
use Illuminate\Console\Command;

class RecalculateAttendance extends Command
{
    protected $signature = 'attendance:recalculate {date? : Date YYYY-MM-DD (default today)}';

    protected $description = 'Recalculate late/early minutes and status from stored check-in/out times';

    public function handle(AttendanceCalculationService $calculationService): int
    {
        $date = $this->argument('date') ?? now(config('services.zkteco.device_timezone', 'Asia/Karachi'))->toDateString();

        $records = Attendance::with('employee')->whereDate('date', $date)->get();
        $updated = 0;

        foreach ($records as $attendance) {
            if (! $attendance->employee || ! $attendance->check_in) {
                continue;
            }

            $calculationService->recalculate($attendance);
            $updated++;
        }

        $this->info("Recalculated {$updated} attendance record(s) for {$date}.");

        return Command::SUCCESS;
    }
}
