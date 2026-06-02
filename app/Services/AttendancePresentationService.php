<?php

namespace App\Services;

use App\Models\Attendance;

class AttendancePresentationService
{
    public function __construct(
        private readonly WorkdayService $workdayService,
    ) {}

    public function displayStatus(Attendance $attendance): string
    {
        $employee = $attendance->relationLoaded('employee') ? $attendance->employee : $attendance->employee()->first();

        if (
            $employee
            && $this->workdayService->isWorkFromHomeForEmployee($attendance->date, $employee)
            && in_array($attendance->status, ['Absent', 'WFH'], true)
            && ! $attendance->check_in
        ) {
            return 'WFH';
        }

        if ($attendance->is_early_departure && $attendance->status === 'Present') {
            return 'Early Out';
        }

        return $attendance->status;
    }

    public function source(Attendance $attendance): string
    {
        if ($attendance->status_manual || $attendance->times_manual) {
            return 'manual';
        }

        $employee = $attendance->relationLoaded('employee') ? $attendance->employee : $attendance->employee()->first();

        if (
            $employee
            && $this->workdayService->isWorkFromHomeForEmployee($attendance->date, $employee)
            && ! $attendance->check_in
        ) {
            return 'wfh';
        }

        if ($attendance->check_in) {
            return 'biometric';
        }

        return 'manual';
    }
}
