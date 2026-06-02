<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;

class LeaveRequestService
{
    /**
     * Team lead user for a team who may recommend leave (has leaves.recommend).
     */
    public function recommenderUserForTeam(?Team $team): ?User
    {
        if (! $team?->team_lead_id) {
            return null;
        }

        $user = User::query()
            ->where('employee_id', $team->team_lead_id)
            ->where('is_active', true)
            ->first();

        if (! $user || ! $user->hasPermission('leaves.recommend')) {
            return null;
        }

        return $user;
    }

    public function hasRecommenderForTeam(?Team $team): bool
    {
        return $this->recommenderUserForTeam($team) !== null;
    }

    public function initialStatusForEmployee(Employee $employee): string
    {
        $team = $employee->team;

        if (
            $team
            && (int) $team->team_lead_id !== (int) $employee->id
            && $this->hasRecommenderForTeam($team)
        ) {
            return LeaveRequest::STATUS_PENDING_TEAM_LEAD;
        }

        return LeaveRequest::STATUS_PENDING_SUPER_ADMIN;
    }

    public function canRecommendLeave(User $user, LeaveRequest $leave): bool
    {
        if (! $user->hasPermission('leaves.recommend') || ! $user->employee_id || ! $leave->team_id) {
            return false;
        }

        return Team::query()
            ->where('id', $leave->team_id)
            ->where('team_lead_id', $user->employee_id)
            ->exists();
    }

    public function userCanRecommendLeaves(User $user): bool
    {
        if (! $user->hasPermission('leaves.recommend') || ! $user->employee_id) {
            return false;
        }

        return Team::where('team_lead_id', $user->employee_id)->exists();
    }

    /**
     * @deprecated Use userCanRecommendLeaves()
     */
    public function userLeadsAnyTeam(User $user): bool
    {
        return $this->userCanRecommendLeaves($user);
    }

    /**
     * @return list<int>
     */
    public function teamIdsForRecommender(User $user): array
    {
        if (! $user->hasPermission('leaves.recommend') || ! $user->employee_id) {
            return [];
        }

        return Team::where('team_lead_id', $user->employee_id)->pluck('id')->all();
    }

    public function canFinalApprove(User $user): bool
    {
        return $user->isSuperAdmin() || $user->hasPermission('leaves.final_approve');
    }

    public function hasOverlappingLeave(Employee $employee, string $startDate, string $endDate, ?int $exceptId = null): bool
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        $query = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', [
                LeaveRequest::STATUS_PENDING_TEAM_LEAD,
                LeaveRequest::STATUS_PENDING_SUPER_ADMIN,
                LeaveRequest::STATUS_APPROVED,
            ])
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start);

        if ($exceptId) {
            $query->where('id', '!=', $exceptId);
        }

        return $query->exists();
    }
}
