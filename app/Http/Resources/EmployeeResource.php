<?php

namespace App\Http\Resources;

use App\Services\OfficeScheduleService;
use App\Services\TeamOverviewService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $overview = app(TeamOverviewService::class);
        $scheduleService = app(OfficeScheduleService::class);
        $todayHours = $scheduleService->resolveForEmployee($this->resource, now());
        $shiftStart = $this->formatShiftTime($this->office_start_time)
            ?? $this->formatShiftTime($todayHours['start'])
            ?? '09:00 AM';
        $shiftEnd = $this->formatShiftTime($this->office_end_time)
            ?? $this->formatShiftTime($todayHours['end'])
            ?? '06:00 PM';

        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'name' => $this->name,
            'department' => $this->department,
            'team_id' => $this->team_id,
            'team' => $this->whenLoaded('team', function () use ($overview) {
                return [
                    'id' => $this->team->id,
                    'name' => $this->team->name,
                    'color' => $overview->colorForTeam($this->team),
                ];
            }),
            'position' => $this->position,
            'role' => $this->position,
            'zk_user_id' => $this->zk_user_id,
            'email' => $this->email,
            'phone' => $this->phone,
            'location' => $this->location,
            'joining_date' => $this->joining_date?->format('Y-m-d'),
            'join_date' => $this->joining_date?->format('Y-m-d'),
            'office_start_time' => $this->office_start_time,
            'office_end_time' => $this->office_end_time,
            'shift_start' => $shiftStart,
            'shift_end' => $shiftEnd,
            'work_days' => $this->office_start_time && $this->office_end_time
                ? 'Custom (all days)'
                : ($this->team_id ? 'Team weekly schedule' : 'Company weekly schedule'),
            'shift_source' => $todayHours['source'],
            'wfh_allowed' => $this->team_id
                ? 'Yes — team & individual'
                : 'No',
            'device_mode' => 'Fingerprint',
            'late_grace_minutes' => $this->late_grace_minutes ?? 0,
            'early_grace_minutes' => $this->early_grace_minutes ?? 0,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),
        ];
    }

    private function formatShiftTime(mixed $time): ?string
    {
        if (! $time) {
            return null;
        }

        $value = is_string($time) ? $time : (string) $time;

        try {
            return Carbon::parse($value)->format('h:i A');
        } catch (\Throwable) {
            return substr($value, 0, 5);
        }
    }
}
