<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class EmployeeStatsService
{
    public function __construct(
        private readonly WorkdayService $workdayService,
        private readonly AttendancePresentationService $presentation,
    ) {}

    /**
     * @return array{
     *   present_days: int,
     *   late_days: int,
     *   absent_days: int,
     *   wfh_days: int,
     *   avg_hours_per_day: float,
     *   attendance_rate_percent: int,
     *   total_hours: float,
     *   overtime_hours: float
     * }
     */
    public function monthlyStats(Employee $employee, string $month): array
    {
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $records = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->keyBy(fn ($r) => $r->date->format('Y-m-d'));

        $presentDays = 0;
        $lateDays = 0;
        $absentDays = 0;
        $wfhDays = 0;
        $totalHours = 0.0;
        $overtimeHours = 0.0;
        $expectedWorkingDays = 0;
        $attendedWorkingDays = 0;

        foreach (CarbonPeriod::create($start, $end) as $day) {
            $dateStr = $day->toDateString();
            $record = $records->get($dateStr);

            if ($this->workdayService->isWorkFromHomeForEmployee($day, $employee)) {
                $wfhDays++;
                continue;
            }

            if (! $this->workdayService->isWorkingDayForEmployee($day, $employee)) {
                continue;
            }

            $expectedWorkingDays++;

            if (! $record) {
                $absentDays++;
                continue;
            }

            $record->setRelation('employee', $employee);
            $displayStatus = $this->presentation->displayStatus($record);
            $hours = (float) ($record->work_hours ?? 0);
            $totalHours += $hours;

            if ($hours > 8) {
                $overtimeHours += $hours - 8;
            }

            match ($displayStatus) {
                'Present', 'Early Out' => $presentDays++,
                'Late' => $lateDays++,
                'Half Day' => $presentDays++,
                'WFH' => $wfhDays++,
                default => $absentDays++,
            };

            if (in_array($displayStatus, ['Present', 'Late', 'Half Day', 'Early Out'], true)) {
                $attendedWorkingDays++;
            }
        }

        $daysWithHours = $presentDays + $lateDays;
        $avgHours = $daysWithHours > 0
            ? round($totalHours / $daysWithHours, 1)
            : 0.0;

        $rate = $expectedWorkingDays > 0
            ? (int) round(($attendedWorkingDays / $expectedWorkingDays) * 100)
            : 0;

        return [
            'present_days' => $presentDays,
            'late_days' => $lateDays,
            'absent_days' => $absentDays,
            'wfh_days' => $wfhDays,
            'avg_hours_per_day' => $avgHours,
            'attendance_rate_percent' => min(100, max(0, $rate)),
            'total_hours' => round($totalHours, 1),
            'overtime_hours' => round($overtimeHours, 1),
        ];
    }
}
