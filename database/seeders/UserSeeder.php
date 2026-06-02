<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $superRole = Role::where('name', User::ROLE_SUPER_ADMIN)->first();

        User::updateOrCreate(
            ['email' => 'super@oveelabs.com'],
            [
                'name' => 'Super Admin',
                'password' => Hash::make('super123'),
                'role' => User::ROLE_SUPER_ADMIN,
                'role_id' => $superRole?->id,
                'employee_id' => null,
                'is_active' => true,
            ]
        );

        $adminRole = Role::where('name', 'admin')->first();
        User::updateOrCreate(
            ['email' => 'admin@oveelabs.com'],
            [
                'name' => 'Sub Admin',
                'password' => Hash::make('admin123'),
                'role' => 'admin',
                'role_id' => $adminRole?->id,
                'employee_id' => null,
                'is_active' => true,
            ]
        );

        $hrRole = Role::where('name', 'hr')->first();
        User::updateOrCreate(
            ['email' => 'hr@oveelabs.com'],
            [
                'name' => 'HR Manager',
                'password' => Hash::make('hr123'),
                'role' => 'hr',
                'role_id' => $hrRole?->id,
                'employee_id' => null,
                'is_active' => true,
            ]
        );
    }
}
