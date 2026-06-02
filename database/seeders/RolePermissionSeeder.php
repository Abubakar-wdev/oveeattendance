<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * @var array<string, array<string>>
     */
    private array $rolePermissions = [
        'admin' => [
            'employees.view',
            'employees.create',
            'employees.update',
            'employees.delete',
            'attendance.view_all',
            'attendance.sync',
            'attendance.mark_absent',
            'attendance.view_own',
            'teams.view',
            'teams.create',
            'teams.update',
            'teams.delete',
            'wfh.create',
            'wfh.delete',
            'wfh.view_all',
            'reports.view',
            'reports.export',
            'profile.view_own',
            'profile.update_own',
        ],
        'hr' => [
            'employees.view',
            'employees.create',
            'employees.update',
            'attendance.view_all',
            'attendance.sync',
            'attendance.mark_absent',
            'attendance.view_own',
            'teams.view',
            'teams.update',
            'wfh.create',
            'wfh.delete',
            'wfh.view_all',
            'reports.view',
            'reports.export',
            'profile.view_own',
            'profile.update_own',
        ],
        'employee' => [
            'attendance.view_own',
            'wfh.create',
            'leaves.apply',
            'leaves.view_own',
            'profile.view_own',
            'profile.update_own',
        ],
        'team_lead' => [
            'attendance.view_own',
            'wfh.create',
            'leaves.apply',
            'leaves.view_own',
            'leaves.recommend',
            'profile.view_own',
            'profile.update_own',
        ],
    ];

    public function run(): void
    {
        $roleMeta = [
            'admin' => [
                'display_name' => 'Administrator',
                'description' => 'Sub-admin with configurable permissions',
                'is_system' => true,
            ],
            'hr' => [
                'display_name' => 'Human Resources',
                'description' => 'HR operations and reporting',
                'is_system' => true,
            ],
            'employee' => [
                'display_name' => 'Employee',
                'description' => 'Self-service attendance access',
                'is_system' => true,
            ],
            'team_lead' => [
                'display_name' => 'Team Lead',
                'description' => 'Head of a team; recommends leave before super admin approval',
                'is_system' => true,
            ],
        ];

        Role::updateOrCreate(
            ['name' => User::ROLE_SUPER_ADMIN],
            [
                'display_name' => 'Super Administrator',
                'description' => 'Full access; manages roles, permissions, and sub-admins',
                'is_system' => true,
                'is_assignable' => false,
            ]
        );

        $allPermissionNames = collect($this->rolePermissions)->flatten()->unique()->values();

        foreach ($allPermissionNames as $name) {
            Permission::updateOrCreate(
                ['name' => $name],
                ['display_name' => str_replace(['.', '_'], [' — ', ' '], ucfirst($name))]
            );
        }

        $permissionsByName = Permission::all()->keyBy('name');

        foreach ($this->rolePermissions as $roleName => $permissionNames) {
            $meta = $roleMeta[$roleName];
            $role = Role::updateOrCreate(
                ['name' => $roleName],
                [
                    'display_name' => $meta['display_name'],
                    'description' => $meta['description'],
                    'is_system' => $meta['is_system'],
                    'is_assignable' => true,
                ]
            );

            $permissionIds = collect($permissionNames)
                ->map(fn ($name) => $permissionsByName[$name]->id)
                ->all();

            $role->permissions()->sync($permissionIds);
        }

        Role::clearPermissionCache();
    }
}
