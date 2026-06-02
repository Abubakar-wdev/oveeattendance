<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\Team;
use Carbon\Carbon;

class TeamOverviewService
{
    private const TEAM_COLORS = [
        '#3B82F6',
        '#10B981',
        '#8B5CF6',
        '#F59E0B',
        '#EC4899',
        '#06B6D4',
        '#EF4444',
        '#6366F1',
    ];

    public function __construct(
        private readonly WorkdayService $workdayService,
    ) {}

    public function colorForTeam(Team $team): string
    {
        if ($team->color) {
            return $team->color;
        }

        return self::TEAM_COLORS[$team->id % count(self::TEAM_COLORS)];
    }

    public function isTeamWideWfhToday(Team $team, string|Carbon $date): bool
    {
        $day = $this->workdayService->parseDate($date)->toDateString();

        return Holiday::query()
            ->whereDate('date', $day)
            ->where('type', Holiday::TYPE_WORK_FROM_HOME)
            ->where('team_id', $team->id)
            ->whereNull('employee_id')
            ->exists();
    }

    /**
     * @return array{
     *   work_mode_today: string,
     *   employee_count: int,
     *   present_count: int,
     *   wfh_count: int,
     *   absent_count: int,
     *   pending_count: int,
     *   members: array<int, array{id: int, name: string}>
     * }
     */
    public function statsForTeam(Team $team, string|Carbon $date): array
    {
        $employees = $team->employees()->active()->orderBy('name')->get();
        $attendanceByEmployee = \App\Models\Attendance::query()
            ->whereDate('date', $this->workdayService->parseDate($date)->toDateString())
            ->whereIn('employee_id', $employees->pluck('id'))
            ->get()
            ->keyBy('employee_id');

        $teamWideWfh = $this->isTeamWideWfhToday($team, $date);
        $workModeToday = $teamWideWfh ? 'wfh' : 'onsite';

        $presentCount = 0;
        $wfhCount = 0;
        $absentCount = 0;
        $pendingCount = 0;

        foreach ($employees as $employee) {
            $record = $attendanceByEmployee->get($employee->id);
            $isWfh = $teamWideWfh || $this->workdayService->isWorkFromHomeForEmployee($date, $employee);

            if ($isWfh) {
                $wfhCount++;
                if (! $record) {
                    $pendingCount++;
                }
                continue;
            }

            if (! $this->workdayService->isWorkingDayForEmployee($date, $employee)) {
                continue;
            }

            if ($record?->check_in) {
                $presentCount++;
            } elseif ($record?->status === 'Absent') {
                $absentCount++;
            } else {
                $pendingCount++;
            }
        }

        return [
            'work_mode_today' => $workModeToday,
            'employee_count' => $employees->count(),
            'present_count' => $presentCount,
            'wfh_count' => $wfhCount,
            'absent_count' => $absentCount,
            'pending_count' => $pendingCount,
            'members' => $employees->take(4)->map(fn ($e) => [
                'id' => $e->id,
                'name' => $e->name,
            ])->values()->all(),
        ];
    }
}
