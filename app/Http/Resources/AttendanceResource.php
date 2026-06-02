<?php

namespace App\Http\Resources;

use App\Services\AttendancePresentationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $presentation = app(AttendancePresentationService::class);

        return [
            'id' => $this->id,
            'date' => $this->date?->format('Y-m-d'),
            'check_in' => $this->check_in?->format('H:i'),
            'check_out' => $this->check_out?->format('H:i'),
            'status' => $presentation->displayStatus($this->resource),
            'status_raw' => $this->status,
            'status_manual' => $this->status_manual,
            'times_manual' => $this->times_manual,
            'source' => $presentation->source($this->resource),
            'work_hours' => $this->work_hours,
            'is_late' => $this->is_late,
            'late_minutes' => $this->late_minutes,
            'is_early_departure' => $this->is_early_departure,
            'early_departure_minutes' => $this->early_departure_minutes,
            'employee' => new EmployeeResource($this->whenLoaded('employee')),
        ];
    }
}
