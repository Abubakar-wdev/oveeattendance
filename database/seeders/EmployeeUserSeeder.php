<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Optional: links the first active employee to a demo login (employee@oveelabs.com / employee123).
 */
class EmployeeUserSeeder extends Seeder
{
    public function run(): void
    {
        $employee = Employee::active()->orderBy('id')->first();

        if (! $employee) {
            return;
        }

        $employeeRole = Role::where('name', 'employee')->first();

        User::updateOrCreate(
            ['email' => 'employee@oveelabs.com'],
            [
                'name' => $employee->name,
                'password' => Hash::make('employee123'),
                'role' => 'employee',
                'role_id' => $employeeRole?->id,
                'employee_id' => $employee->id,
                'is_active' => true,
            ]
        );
    }
}
