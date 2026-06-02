<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Services\TeamLeadService;
use Illuminate\Console\Command;

class SyncTeamLeadRoles extends Command
{
    protected $signature = 'team-leads:sync-roles';

    protected $description = 'Sync user roles for all employees assigned as team lead on a team';

    public function handle(TeamLeadService $teamLeadService): int
    {
        $leadIds = Team::query()
            ->whereNotNull('team_lead_id')
            ->pluck('team_lead_id')
            ->unique();

        $synced = 0;

        foreach ($leadIds as $employeeId) {
            $teamLeadService->syncUserRoleForEmployee((int) $employeeId);
            $synced++;
        }

        $this->info("Synced roles for {$synced} team lead(s).");

        return Command::SUCCESS;
    }
}
