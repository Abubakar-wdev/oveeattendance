<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Holiday;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class WorkdayService
{
    public function parseDate(string|Carbon $date): Carbon
    {
        $timezone = config('services.zkteco.device_timezone', 'Asia/Karachi');

        return $date instanceof Carbon
            ? $date->copy()->timezone($timezone)->startOfDay()
            : Carbon::parse($date, $timezone)->startOfDay();
    }

    public function isWeekend(string|Carbon $date): bool
    {
        $day = $this->parseDate($date);

        return $day->isSaturday() || $day->isSunday();
    }

    public function isPublicHoliday(string|Carbon $date): bool
    {
        $day = $this->parseDate($date)->toDateString();

        return Holiday::query()
            ->whereDate('date', $day)
            ->where('type', Holiday::TYPE_PUBLIC_HOLIDAY)
            ->companyWide()
            ->exists();
    }

    private function hasCalendarEntryForEmployee(
        string|Carbon $date,
        Employee $employee,
        string $type
    ): bool {
        $day = $this->parseDate($date)->toDateString();

        return Holiday::query()
            ->whereDate('date', $day)
            ->where('type', $type)
            ->where(function ($query) use ($employee) {
                $query->where('employee_id', $employee->id);

                if ($employee->team_id) {
                    $query->orWhere(function ($teamQuery) use ($employee) {
                        $teamQuery->where('team_id', $employee->team_id)
                            ->whereNull('employee_id');
                    });
                }
            })
            ->exists();
    }

    public function isWorkFromHomeForEmployee(string|Carbon $date, Employee $employee): bool
    {
        return $this->hasCalendarEntryForEmployee($date, $employee, Holiday::TYPE_WORK_FROM_HOME);
    }

    public function isExtraWorkingForEmployee(string|Carbon $date, Employee $employee): bool
    {
        return $this->hasCalendarEntryForEmployee($date, $employee, Holiday::TYPE_EXTRA_WORKING);
    }

    public function isWorkingDayForEmployee(string|Carbon $date, Employee $employee): bool
    {
        if ($this->isWorkFromHomeForEmployee($date, $employee)) {
            return false;
        }

        if ($this->isExtraWorkingForEmployee($date, $employee)) {
            return true;
        }

        if ($this->isWeekend($date)) {
            return false;
        }

        if ($this->isPublicHoliday($date)) {
            return false;
        }

        return true;
    }

    /** Company-wide: weekday, not a public holiday. */
    public function isWorkingDay(string|Carbon $date): bool
    {
        return ! $this->isWeekend($date) && ! $this->isPublicHoliday($date);
    }

    public function resolveDayTypeForEmployee(string|Carbon $date, Employee $employee): string
    {
        if ($this->isWorkFromHomeForEmployee($date, $employee)) {
            return 'work_from_home';
        }

        if ($this->isExtraWorkingForEmployee($date, $employee)) {
            return 'extra_working';
        }

        if ($this->isWeekend($date)) {
            return 'weekend';
        }

        if ($this->isPublicHoliday($date)) {
            return 'public_holiday';
        }

        return 'working';
    }

    public function resolveDayType(string|Carbon $date): string
    {
        if ($this->isWeekend($date)) {
            return 'weekend';
        }

        if ($this->isPublicHoliday($date)) {
            return 'public_holiday';
        }

        return 'working';
    }

    /**
     * @return Collection<int, Holiday>
     */
    public function calendarDaysForMonth(int $year, int $month): Collection
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return Holiday::query()
            ->with(['team', 'employee'])
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('date')
            ->orderBy('type')
            ->get();
    }

    public function dayInfo(string|Carbon $date): array
    {
        $parsed = $this->parseDate($date);
        $dayType = $this->resolveDayType($parsed);
        $publicHoliday = Holiday::query()
            ->whereDate('date', $parsed->toDateString())
            ->where('type', Holiday::TYPE_PUBLIC_HOLIDAY)
            ->companyWide()
            ->first();

        $mapEntries = fn ($collection) => $collection->map(fn ($h) => [
            'id' => $h->id,
            'name' => $h->name,
            'team_id' => $h->team_id,
            'team_name' => $h->team?->name,
            'employee_id' => $h->employee_id,
            'employee_name' => $h->employee?->name,
            'scope_label' => $h->employee_id
                ? 'Individual: '.($h->employee?->name ?? '')
                : ($h->team_id ? 'Team: '.($h->team?->name ?? '') : 'Company-wide'),
        ])->values();

        $teamWfh = Holiday::query()
            ->whereDate('date', $parsed->toDateString())
            ->where('type', Holiday::TYPE_WORK_FROM_HOME)
            ->whereNotNull('team_id')
            ->whereNull('employee_id')
            ->with('team')
            ->get();

        $individualWfh = Holiday::query()
            ->whereDate('date', $parsed->toDateString())
            ->where('type', Holiday::TYPE_WORK_FROM_HOME)
            ->whereNotNull('employee_id')
            ->with('employee')
            ->get();

        $extraWorking = Holiday::query()
            ->whereDate('date', $parsed->toDateString())
            ->where('type', Holiday::TYPE_EXTRA_WORKING)
            ->with(['team', 'employee'])
            ->get();

        return [
            'date' => $parsed->toDateString(),
            'day_type' => $dayType,
            'is_weekend' => $dayType === 'weekend',
            'is_public_holiday' => $dayType === 'public_holiday',
            'is_work_from_home' => false,
            'is_holiday' => $dayType === 'public_holiday',
            'is_working_day' => $dayType === 'working',
            'event_name' => $publicHoliday?->name,
            'holiday_name' => $publicHoliday?->name,
            'team_wfh' => $mapEntries($teamWfh),
            'individual_wfh' => $mapEntries($individualWfh),
            'extra_working' => $mapEntries($extraWorking),
        ];
    }

    /**
     * @return array{total_active: int, expected_onsite: int, work_from_home: int, extra_working: int, checked_in: int, absent_so_far: int}
     */
    public function attendanceSummaryForDate(string|Carbon $date): array
    {
        $day = $this->parseDate($date)->toDateString();
        $employees = Employee::active()->get();
        $attendanceByEmployee = \App\Models\Attendance::query()
            ->whereDate('date', $day)
            ->get()
            ->keyBy('employee_id');

        $expectedOnsite = 0;
        $workFromHome = 0;
        $extraWorking = 0;
        $checkedIn = 0;
        $absentSoFar = 0;

        foreach ($employees as $employee) {
            if ($this->isExtraWorkingForEmployee($date, $employee)) {
                $extraWorking++;
            }

            if (! $this->isWorkingDayForEmployee($date, $employee)) {
                if ($this->isWorkFromHomeForEmployee($date, $employee)) {
                    $workFromHome++;
                }
                continue;
            }

            $expectedOnsite++;
            $record = $attendanceByEmployee->get($employee->id);

            if ($record && $record->check_in) {
                $checkedIn++;
            } else {
                $absentSoFar++;
            }
        }

        return [
            'date' => $day,
            'total_active' => $employees->count(),
            'expected_onsite' => $expectedOnsite,
            'work_from_home' => $workFromHome,
            'extra_working' => $extraWorking,
            'checked_in' => $checkedIn,
            'absent_so_far' => $absentSoFar,
            'is_company_non_working' => ! $this->isWorkingDay($date),
        ];
    }
}
