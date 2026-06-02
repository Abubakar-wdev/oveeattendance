<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            'leaves.apply' => 'Apply for leave',
            'leaves.view_own' => 'View own leave requests',
            'leaves.recommend' => 'Leave recommendation (team lead)',
            'leaves.final_approve' => 'Leave final approval',
        ];

        foreach ($permissions as $name => $displayName) {
            Permission::updateOrCreate(
                ['name' => $name],
                ['display_name' => $displayName]
            );
        }

        $employeeRole = Role::where('name', 'employee')->first();
        if ($employeeRole) {
            $ids = Permission::whereIn('name', array_keys($permissions))->pluck('id');
            $employeeRole->permissions()->syncWithoutDetaching($ids);
        }

        Role::clearPermissionCache();
    }

    public function down(): void
    {
        Permission::whereIn('name', ['leaves.apply', 'leaves.view_own'])->delete();
        Role::clearPermissionCache();
    }
};
