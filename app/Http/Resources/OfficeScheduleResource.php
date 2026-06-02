<?php

namespace App\Http\Resources;

use App\Models\OfficeSchedule;
use App\Services\OfficeScheduleService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OfficeSchedule */
class OfficeScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $service = app(OfficeScheduleService::class);

        return [
            'team_id' => $this->team_id,
            'day_of_week' => $this->day_of_week,
            'day_name' => OfficeSchedule::DAYS[$this->day_of_week] ?? 'Unknown',
            'is_working_day' => (bool) $this->is_working_day,
            'start_time' => $service->normalizeTime($this->start_time),
            'end_time' => $service->normalizeTime($this->end_time),
        ];
    }
}
