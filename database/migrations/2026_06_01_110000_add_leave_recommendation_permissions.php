<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            'leaves.recommend' => 'Leave recommendation (team lead)',
            'leaves.final_approve' => 'Leave final approval',
        ];

        foreach ($permissions as $name => $displayName) {
            Permission::updateOrCreate(
                ['name' => $name],
                ['display_name' => $displayName]
            );
        }

        Role::clearPermissionCache();
    }

    public function down(): void
    {
        Permission::whereIn('name', ['leaves.recommend', 'leaves.final_approve'])->delete();
        Role::clearPermissionCache();
    }
};
