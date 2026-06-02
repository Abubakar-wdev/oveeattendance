<?php

namespace App\Http\Resources;

use App\Models\LeaveRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeaveRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var LeaveRequest $leave */
        $leave = $this->resource;

        return [
            'id' => $leave->id,
            'leave_type' => $leave->leave_type,
            'leave_type_label' => ucfirst(str_replace('_', ' ', $leave->leave_type)),
            'start_date' => $leave->start_date?->format('Y-m-d'),
            'end_date' => $leave->end_date?->format('Y-m-d'),
            'reason' => $leave->reason,
            'status' => $leave->status,
            'status_label' => $leave->statusLabel(),
            'rejected_by_stage' => $leave->rejected_by_stage,
            'team_lead_reviewed_at' => $leave->team_lead_reviewed_at?->toIso8601String(),
            'team_lead_comment' => $leave->team_lead_comment,
            'super_admin_reviewed_at' => $leave->super_admin_reviewed_at?->toIso8601String(),
            'super_admin_comment' => $leave->super_admin_comment,
            'employee' => $this->whenLoaded('employee', fn () => [
                'id' => $leave->employee->id,
                'name' => $leave->employee->name,
                'employee_id' => $leave->employee->employee_id,
                'department' => $leave->employee->department,
            ]),
            'team' => $this->whenLoaded('team', fn () => $leave->team ? [
                'id' => $leave->team->id,
                'name' => $leave->team->name,
            ] : null),
            'team_lead_reviewer' => $this->whenLoaded('teamLeadReviewer', fn () => $leave->teamLeadReviewer ? [
                'id' => $leave->teamLeadReviewer->id,
                'name' => $leave->teamLeadReviewer->name,
            ] : null),
            'super_admin_reviewer' => $this->whenLoaded('superAdminReviewer', fn () => $leave->superAdminReviewer ? [
                'id' => $leave->superAdminReviewer->id,
                'name' => $leave->superAdminReviewer->name,
            ] : null),
            'created_at' => $leave->created_at?->toIso8601String(),
        ];
    }
}
