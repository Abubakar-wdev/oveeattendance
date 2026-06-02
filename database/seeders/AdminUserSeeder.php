<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    /**
     * Seed the application's default admin users.
     */
    public function run(): void
    {
        $adminRole = Role::where('name', 'admin')->first();

        User::updateOrCreate(
            ['email' => env('DEFAULT_ADMIN_EMAIL', 'admin@test.com')],
            [
                'name' => env('DEFAULT_ADMIN_NAME', 'Admin'),
                'password' => env('DEFAULT_ADMIN_PASSWORD', 'Admin@12345'),
                'role' => 'admin',
                'role_id' => $adminRole?->id,
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => 'Admin',
                'password' => 'password',
                'role' => 'admin',
                'role_id' => $adminRole?->id,
                'is_active' => true,
            ]
        );
    }
}
