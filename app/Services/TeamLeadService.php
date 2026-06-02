<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use App\Services\LeaveRequestService;
use Illuminate\Http\Exceptions\HttpResponseException;

class TeamLeadService
{
    public const ROLE_NAME = User::ROLE_TEAM_LEAD;

    /**
     * Assign or remove the team lead for a team. Ensures the lead belongs to the team
     * and syncs login roles when the assignment changes.
     */
    public function assignTeamLead(Team $team, ?int $employeeId): Team
    {
        $previousLeadId = $team->team_lead_id ? (int) $team->team_lead_id : null;
        $newLeadId = $employeeId ? (int) $employeeId : null;

        if ($previousLeadId === $newLeadId) {
            if ($newLeadId) {
                $this->syncUserRoleForEmployee($newLeadId);
            }

            return $team;
        }

        if ($newLeadId) {
            $employee = Employee::query()->find($newLeadId);

            if (! $employee || ! $employee->is_active) {
                $this->abortValidation('Team lead must be an active employee');
            }

            if ((int) $employee->team_id !== (int) $team->id) {
                $employee->update(['team_id' => $team->id]);
            }

            $team->update(['team_lead_id' => $newLeadId]);
            $this->syncUserRoleForEmployee($newLeadId);
        } else {
            $team->update(['team_lead_id' => null]);
            $this->escalatePendingLeavesWithoutRecommender($team);
        }

        if ($previousLeadId && $previousLeadId !== $newLeadId) {
            $this->syncUserRoleForEmployee($previousLeadId);
        }

        $team->refresh();
        if ($team->team_lead_id && ! app(LeaveRequestService::class)->hasRecommenderForTeam($team)) {
            $this->escalatePendingLeavesWithoutRecommender($team);
        }

        return $team->fresh(['teamLead']);
    }

    /**
     * When an employee moves to another team or is unassigned, remove them as lead of the old team.
     */
    public function handleEmployeeTeamChange(Employee $employee, ?int $previousTeamId): void
    {
        if (! $previousTeamId || (int) $previousTeamId === (int) $employee->team_id) {
            return;
        }

        $teams = Team::query()
            ->where('id', $previousTeamId)
            ->where('team_lead_id', $employee->id)
            ->get();

        foreach ($teams as $team) {
            $team->update(['team_lead_id' => null]);
            $this->escalatePendingLeavesWithoutRecommender($team);
        }

        $this->syncUserRoleForEmployee($employee->id);
    }

    /**
     * Clear team lead references when an employee is deactivated.
     */
    public function handleEmployeeDeactivated(Employee $employee): void
    {
        $affectedLeadIds = Team::query()
            ->where('team_lead_id', $employee->id)
            ->pluck('team_lead_id')
            ->unique()
            ->all();

        $teams = Team::query()->where('team_lead_id', $employee->id)->get();

        foreach ($teams as $team) {
            $team->update(['team_lead_id' => null]);
            $this->escalatePendingLeavesWithoutRecommender($team);
        }

        foreach ($affectedLeadIds as $leadId) {
            $this->syncUserRoleForEmployee((int) $leadId);
        }
    }

    /**
     * Forward pending team-lead requests to super admin when no recommender is configured.
     */
    private function escalatePendingLeavesWithoutRecommender(Team $team): void
    {
        $leaveService = app(LeaveRequestService::class);

        if ($leaveService->hasRecommenderForTeam($team->fresh())) {
            return;
        }

        LeaveRequest::query()
            ->where('team_id', $team->id)
            ->where('status', LeaveRequest::STATUS_PENDING_TEAM_LEAD)
            ->update(['status' => LeaveRequest::STATUS_PENDING_SUPER_ADMIN]);
    }

    public function leadsAnyTeam(int $employeeId): bool
    {
        return Team::query()->where('team_lead_id', $employeeId)->exists();
    }

    public function teamLeadHasActiveLogin(int $employeeId): bool
    {
        return User::query()
            ->where('employee_id', $employeeId)
            ->where('is_active', true)
            ->exists();
    }

    /**
     * Promote to team_lead when leading a team; demote to employee when no longer leading.
     */
    public function syncUserRoleForEmployee(?int $employeeId): void
    {
        if (! $employeeId) {
            return;
        }

        $user = User::query()
            ->where('employee_id', $employeeId)
            ->where('is_active', true)
            ->first();

        if (! $user || $user->isSuperAdmin()) {
            return;
        }

        if (in_array($user->role, ['admin', 'hr'], true)) {
            return;
        }

        $leadsTeam = $this->leadsAnyTeam($employeeId);
        $teamLeadRole = Role::query()->where('name', self::ROLE_NAME)->first();
        $employeeRole = Role::query()->where('name', 'employee')->first();

        if ($leadsTeam && $teamLeadRole) {
            if ($user->role !== self::ROLE_NAME) {
                $user->assignRole($teamLeadRole);
            }

            return;
        }

        if (! $leadsTeam && $user->role === self::ROLE_NAME && $employeeRole) {
            $user->assignRole($employeeRole);
        }
    }

    private function abortValidation(string $message): never
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => $message,
        ], 422));
    }
}
