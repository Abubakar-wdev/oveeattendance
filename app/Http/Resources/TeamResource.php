<?php

namespace App\Http\Resources;

use App\Services\TeamLeadService;
use App\Services\TeamOverviewService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeamResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $overview = app(TeamOverviewService::class);
        $date = $request->query('date') ?? now()->toDateString();
        $stats = $overview->statsForTeam($this->resource, $date);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'team_lead_id' => $this->team_lead_id,
            'team_lead' => $this->whenLoaded('teamLead', function () {
                if (! $this->teamLead) {
                    return null;
                }

                $teamLeadService = app(TeamLeadService::class);

                return [
                    'id' => $this->teamLead->id,
                    'name' => $this->teamLead->name,
                    'employee_id' => $this->teamLead->employee_id,
                    'has_login' => $teamLeadService->teamLeadHasActiveLogin($this->teamLead->id),
                ];
            }),
            'color' => $overview->colorForTeam($this->resource),
            'employee_count' => $stats['employee_count'],
            'employees_count' => $stats['employee_count'],
            'work_mode_today' => $stats['work_mode_today'],
            'present_count' => $stats['present_count'],
            'wfh_count' => $stats['wfh_count'],
            'absent_count' => $stats['absent_count'],
            'pending_count' => $stats['pending_count'],
            'members' => $stats['members'],
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
        ];
    }
}
