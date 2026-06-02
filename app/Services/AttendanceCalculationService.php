<?php

namespace App\Services;

use App\Models\Attendance;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class AttendanceCalculationService
{
    public function __construct(
        protected OfficeScheduleService $officeScheduleService,
    ) {}

    /**
     * Apply check-in/out wall-clock times (H:i) on the attendance date and recalculate metrics.
     *
     * @param  array{check_in?: string|null, check_out?: string|null}  $times
     */
    public function applyManualTimes(Attendance $attendance, array $times): Attendance
    {
        $timezone = config('services.zkteco.device_timezone', config('app.timezone'));
        $date = $attendance->date?->format('Y-m-d');

        if (! $date) {
            throw ValidationException::withMessages([
                'date' => ['Attendance record has no date.'],
            ]);
        }

        if (array_key_exists('check_in', $times)) {
            $attendance->check_in = $this->parseTimeOnDate($date, $times['check_in'], $timezone);
        }

        if (array_key_exists('check_out', $times)) {
            $attendance->check_out = $this->parseTimeOnDate($date, $times['check_out'], $timezone);
        }

        if ($attendance->check_out && ! $attendance->check_in) {
            throw ValidationException::withMessages([
                'check_in' => ['Check-in is required before setting check-out.'],
            ]);
        }

        if (
            $attendance->check_in
            && $attendance->check_out
            && $attendance->check_out->lessThanOrEqualTo($attendance->check_in)
        ) {
            throw ValidationException::withMessages([
                'check_out' => ['Check-out must be after check-in.'],
            ]);
        }

        $attendance->times_manual = true;

        return $this->recalculate($attendance);
    }

    public function recalculate(Attendance $attendance): Attendance
    {
        $employee = $attendance->employee ?? $attendance->employee()->first();

        if (! $employee || ! $attendance->check_in) {
            $attendance->work_hours = 0;
            $attendance->is_late = false;
            $attendance->late_minutes = 0;
            $attendance->is_early_departure = false;
            $attendance->early_departure_minutes = 0;

            if (! $attendance->status_manual && ! $attendance->check_in) {
                // Keep Absent/WFH as set elsewhere when no punch times.
            }

            $attendance->save();

            return $attendance;
        }

        $timezone = config('services.zkteco.device_timezone', config('app.timezone'));
        $date = $attendance->date->format('Y-m-d');
        $officeHours = $this->officeScheduleService->resolveForEmployee($employee, $date);

        $checkIn = Carbon::parse($attendance->check_in->format('Y-m-d H:i:s'), $timezone);
        $checkOut = $attendance->check_out
            ? Carbon::parse($attendance->check_out->format('Y-m-d H:i:s'), $timezone)
            : null;

        $lateGrace = max(0, (int) ($employee->late_grace_minutes ?? 0));
        $earlyGrace = max(0, (int) ($employee->early_grace_minutes ?? 0));

        $lateThreshold = Carbon::parse("{$date} {$officeHours['start']}", $timezone)->addMinutes($lateGrace);
        $earlyThreshold = Carbon::parse("{$date} {$officeHours['end']}", $timezone)->subMinutes($earlyGrace);

        $lateMinutes = $checkIn->greaterThan($lateThreshold)
            ? (int) $lateThreshold->diffInMinutes($checkIn, true)
            : 0;

        $earlyMinutes = 0;
        $workHours = 0.0;

        if ($checkOut && $checkOut->greaterThan($checkIn)) {
            $workMinutes = (int) $checkIn->diffInMinutes($checkOut, true);
            $workHours = round($workMinutes / 60, 2);

            if ($checkOut->lessThan($earlyThreshold)) {
                $earlyMinutes = (int) $checkOut->diffInMinutes($earlyThreshold, true);
            }
        }

        $status = 'Present';
        if ($workHours > 0 && $workHours < 4) {
            $status = 'Half Day';
        } elseif ($lateMinutes > 0) {
            $status = 'Late';
        }

        $attendance->fill([
            'is_late' => $lateMinutes > 0,
            'late_minutes' => $lateMinutes,
            'is_early_departure' => $earlyMinutes > 0,
            'early_departure_minutes' => $earlyMinutes,
            'work_hours' => $workHours,
        ]);

        if (! $attendance->status_manual) {
            $attendance->status = $status;
        }

        $attendance->save();

        return $attendance->fresh(['employee.team']);
    }

    protected function parseTimeOnDate(string $date, ?string $time, string $timezone): ?Carbon
    {
        if ($time === null || $time === '') {
            return null;
        }

        $normalized = strlen($time) >= 5 ? substr($time, 0, 5) : $time;

        return Carbon::parse("{$date} {$normalized}", $timezone);
    }
}
