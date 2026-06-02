<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\OfficeSchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class OfficeScheduleService
{
    private const CACHE_TTL_SECONDS = 300;

    /**
     * @return array{start: string, end: string, source: 'employee'|'team_schedule'|'company_schedule'|'config'}
     */
    public function resolveForEmployee(Employee $employee, Carbon|string $date): array
    {
        $dateCarbon = $date instanceof Carbon
            ? $date->copy()
            : Carbon::parse($date, config('services.zkteco.device_timezone', 'Asia/Karachi'));

        $employeeStart = $this->normalizeTime($employee->office_start_time);
        $employeeEnd = $this->normalizeTime($employee->office_end_time);

        if ($employeeStart && $employeeEnd) {
            return [
                'start' => $employeeStart,
                'end' => $employeeEnd,
                'source' => 'employee',
            ];
        }

        $dayOfWeek = $dateCarbon->dayOfWeek;

        if ($employee->team_id) {
            $teamSchedule = $this->schedulesForTeam($employee->team_id)->get($dayOfWeek);
            if ($resolved = $this->hoursFromSchedule($teamSchedule)) {
                return [
                    ...$resolved,
                    'source' => 'team_schedule',
                ];
            }
        }

        $companySchedule = $this->schedulesForTeam(null)->get($dayOfWeek);
        if ($resolved = $this->hoursFromSchedule($companySchedule)) {
            return [
                ...$resolved,
                'source' => 'company_schedule',
            ];
        }

        return [
            'start' => $this->normalizeTime(config('services.zkteco.office_start_time', '09:00')),
            'end' => $this->normalizeTime(config('services.zkteco.office_end_time', '18:00')),
            'source' => 'config',
        ];
    }

    /**
     * @return Collection<int, OfficeSchedule>
     */
    public function allOrdered(?int $teamId = null): Collection
    {
        $byDay = $this->schedulesForTeam($teamId);

        return collect(OfficeSchedule::DAYS)->map(function (string $label, int $day) use ($byDay, $teamId) {
            return $byDay->get($day) ?? new OfficeSchedule([
                'team_id' => $teamId,
                'scope_key' => $teamId ?? OfficeSchedule::COMPANY_SCOPE_KEY,
                'day_of_week' => $day,
                'is_working_day' => $day >= 1 && $day <= 5,
                'start_time' => config('services.zkteco.office_start_time', '09:00'),
                'end_time' => config('services.zkteco.office_end_time', '18:00'),
            ]);
        });
    }

    /**
     * @param  array<int, array{day_of_week: int, is_working_day: bool, start_time?: string|null, end_time?: string|null}>  $days
     * @return Collection<int, OfficeSchedule>
     */
    public function upsertMany(array $days, ?int $teamId = null): Collection
    {
        $scopeKey = $teamId ?? OfficeSchedule::COMPANY_SCOPE_KEY;
        $saved = collect();

        foreach ($days as $row) {
            $day = (int) $row['day_of_week'];
            $isWorking = (bool) ($row['is_working_day'] ?? false);

            $saved->push(OfficeSchedule::updateOrCreate(
                [
                    'scope_key' => $scopeKey,
                    'day_of_week' => $day,
                ],
                [
                    'team_id' => $teamId,
                    'is_working_day' => $isWorking,
                    'start_time' => $isWorking ? ($row['start_time'] ?? null) : null,
                    'end_time' => $isWorking ? ($row['end_time'] ?? null) : null,
                ]
            ));
        }

        $this->clearCacheForTeam($teamId);

        return $saved->sortBy('day_of_week')->values();
    }

    public function clearCacheForTeam(?int $teamId): void
    {
        Cache::forget($this->cacheKey($teamId));
    }

    public function normalizeTime(mixed $time): ?string
    {
        if ($time === null || $time === '') {
            return null;
        }

        $value = is_string($time) ? trim($time) : (string) $time;

        if (strlen($value) >= 5) {
            return substr($value, 0, 5);
        }

        return $value;
    }

    /**
     * @return array{start: string, end: string}|null
     */
    private function hoursFromSchedule(?OfficeSchedule $schedule): ?array
    {
        if (! $schedule || ! $schedule->is_working_day || ! $schedule->start_time || ! $schedule->end_time) {
            return null;
        }

        return [
            'start' => $this->normalizeTime($schedule->start_time),
            'end' => $this->normalizeTime($schedule->end_time),
        ];
    }

    /**
     * @return Collection<int, OfficeSchedule>
     */
    private function schedulesForTeam(?int $teamId): Collection
    {
        return Cache::remember($this->cacheKey($teamId), self::CACHE_TTL_SECONDS, function () use ($teamId) {
            $query = OfficeSchedule::query()->orderBy('day_of_week');

            if ($teamId === null) {
                $query->whereNull('team_id');
            } else {
                $query->where('team_id', $teamId);
            }

            return $query->get()->keyBy('day_of_week');
        });
    }

    private function cacheKey(?int $teamId): string
    {
        return 'office_schedules_team_'.($teamId ?? 'company');
    }
}
