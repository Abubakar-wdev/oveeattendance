<?php

namespace App\Http\Resources;

use App\Models\Holiday;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HolidayResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $scopeLabel = 'Company-wide';

        if (in_array($this->type, [Holiday::TYPE_WORK_FROM_HOME, Holiday::TYPE_EXTRA_WORKING], true)) {
            if ($this->employee_id) {
                $scopeLabel = 'Individual: '.($this->employee?->name ?? 'Employee');
            } elseif ($this->team_id) {
                $scopeLabel = 'Team: '.($this->team?->name ?? 'Team');
            }
        }

        $typeLabel = match ($this->type) {
            Holiday::TYPE_WORK_FROM_HOME => 'Work From Home',
            Holiday::TYPE_EXTRA_WORKING => 'Extra Working',
            default => 'Public Holiday',
        };

        return [
            'id' => $this->id,
            'date' => $this->date?->format('Y-m-d'),
            'type' => $this->type,
            'name' => $this->name,
            'team_id' => $this->team_id,
            'employee_id' => $this->employee_id,
            'team' => $this->whenLoaded('team', fn () => [
                'id' => $this->team->id,
                'name' => $this->team->name,
            ]),
            'employee' => $this->whenLoaded('employee', fn () => [
                'id' => $this->employee->id,
                'name' => $this->employee->name,
                'employee_id' => $this->employee->employee_id,
            ]),
            'scope_label' => $scopeLabel,
            'type_label' => $typeLabel,
        ];
    }
}
