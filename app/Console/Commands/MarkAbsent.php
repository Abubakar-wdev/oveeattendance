<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Employee;
use App\Services\WorkdayService;
use Illuminate\Console\Command;

class MarkAbsent extends Command
{
    protected $signature = 'attendance:mark-absent {date? : Date YYYY-MM-DD (default today)}';

    protected $description = 'Mark employees as absent if no attendance record exists for their working day';

    public function handle(WorkdayService $workdayService): int
    {
        $timezone = config('services.zkteco.device_timezone', 'Asia/Karachi');
        $date = $this->argument('date')
            ?? now($timezone)->toDateString();

        $activeEmployees = Employee::active()->get();
        $count = 0;
        $skippedWfh = 0;

        foreach ($activeEmployees as $employee) {
            if (! $workdayService->isWorkingDayForEmployee($date, $employee)) {
                if ($workdayService->isWorkFromHomeForEmployee($date, $employee)) {
                    $skippedWfh++;
                    Attendance::where('employee_id', $employee->id)
                        ->whereDate('date', $date)
                        ->where('status', 'Absent')
                        ->delete();
                }
                continue;
            }

            $exists = Attendance::where('employee_id', $employee->id)
                ->whereDate('date', $date)
                ->exists();

            if (! $exists) {
                Attendance::create([
                    'employee_id' => $employee->id,
                    'date' => $date,
                    'status' => 'Absent',
                ]);
                $count++;
            }
        }

        $this->info("Marked $count employees as absent for $date (skipped $skippedWfh on work-from-home).");

        return Command::SUCCESS;
    }
}
