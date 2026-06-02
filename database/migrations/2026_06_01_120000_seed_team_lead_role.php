<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\TeamLeadService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $teamLeadPermissions = [
        'attendance.view_own',
        'wfh.create',
        'leaves.apply',
        'leaves.view_own',
        'leaves.recommend',
        'profile.view_own',
        'profile.update_own',
    ];

    public function up(): void
    {
        foreach ($this->teamLeadPermissions as $name) {
            Permission::updateOrCreate(
                ['name' => $name],
                ['display_name' => str_replace(['.', '_'], [' — ', ' '], ucfirst($name))]
            );
        }

        $role = Role::updateOrCreate(
            ['name' => TeamLeadService::ROLE_NAME],
            [
                'display_name' => 'Team Lead',
                'description' => 'Head of a team; recommends leave before super admin approval',
                'is_system' => true,
                'is_assignable' => true,
            ]
        );

        $permissionIds = Permission::query()
            ->whereIn('name', $this->teamLeadPermissions)
            ->pluck('id')
            ->all();

        $role->permissions()->sync($permissionIds);
        Role::clearPermissionCache();
    }

    public function down(): void
    {
        $role = Role::query()->where('name', TeamLeadService::ROLE_NAME)->first();

        if ($role) {
            $role->permissions()->detach();
            $role->delete();
        }

        Role::clearPermissionCache();
    }
};
