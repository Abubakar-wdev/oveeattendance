<?php

namespace App\Http\Controllers;

use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::with(['employee.team', 'roleRecord'])->orderBy('name');

        if ($request->query('type') === 'sub_admins') {
            $query->whereNull('employee_id')
                ->where('role', '!=', User::ROLE_SUPER_ADMIN);
        }

        $users = $query->get()->map(fn (User $user) => $this->formatUser($user));

        return response()->json([
            'success' => true,
            'data' => $users,
            'message' => 'Users retrieved',
        ]);
    }

    public function createSubAdmin(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'role_id' => 'required|integer|exists:roles,id',
        ]);

        $role = Role::findOrFail($validated['role_id']);

        if (! $role->is_assignable || $role->name === User::ROLE_SUPER_ADMIN || $role->name === 'employee') {
            return response()->json([
                'success' => false,
                'message' => 'Invalid role for sub-admin',
            ], 422);
        }

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $role->name,
            'role_id' => $role->id,
            'employee_id' => null,
            'is_active' => true,
        ]);

        $user->load('roleRecord');

        return response()->json([
            'success' => true,
            'data' => $this->formatUser($user),
            'message' => 'Sub-admin created',
        ], 201);
    }

    public function createEmployeeAccount(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'role_id' => 'required|integer|exists:roles,id',
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);
        $role = Role::findOrFail($validated['role_id']);

        if (! $role->is_assignable || $role->name === User::ROLE_SUPER_ADMIN) {
            return response()->json([
                'success' => false,
                'message' => 'This role cannot be assigned',
            ], 422);
        }

        if (User::where('employee_id', $employee->id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'This employee already has a user account',
            ], 422);
        }

        $user = User::create([
            'name' => $employee->name,
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $role->name,
            'role_id' => $role->id,
            'employee_id' => $employee->id,
            'is_active' => true,
            'must_change_password' => true,
        ]);

        $user->load(['employee.team', 'roleRecord']);

        return response()->json([
            'success' => true,
            'data' => $this->formatUser($user),
            'message' => 'Employee account created',
        ], 201);
    }

    public function update(Request $request, User $user)
    {
        if ($user->isSuperAdmin()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'role_id' => 'sometimes|integer|exists:roles,id',
            'password' => 'sometimes|string|min:6',
            'is_active' => 'sometimes|boolean',
            'name' => 'sometimes|string|max:255',
        ]);

        if (isset($validated['name'])) {
            $user->name = $validated['name'];
        }

        if (isset($validated['role_id'])) {
            $role = Role::findOrFail($validated['role_id']);
            if (! $role->is_assignable || $role->name === User::ROLE_SUPER_ADMIN) {
                return response()->json([
                    'success' => false,
                    'message' => 'This role cannot be assigned',
                ], 422);
            }
            $user->role = $role->name;
            $user->role_id = $role->id;
            Role::clearPermissionCache($role->name);
        }

        if (isset($validated['password'])) {
            $user->password = Hash::make($validated['password']);
            if ($request->boolean('must_change_password', false)) {
                $user->must_change_password = true;
            }
        }

        if (array_key_exists('is_active', $validated)) {
            $user->is_active = $validated['is_active'];
        }

        $user->save();
        $user->load(['employee.team', 'roleRecord']);

        return response()->json([
            'success' => true,
            'data' => $this->formatUser($user),
            'message' => 'User updated',
        ]);
    }

    public function destroy(User $user)
    {
        if ($user->isSuperAdmin()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $user->update(['is_active' => false]);
        $user->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'User account deactivated',
        ]);
    }

    public function updateEmployeeAccount(Request $request, User $user)
    {
        if (! $user->employee_id) {
            return response()->json([
                'success' => false,
                'message' => 'User is not linked to an employee',
            ], 422);
        }

        $employee = Employee::findOrFail($user->employee_id);

        $validated = $request->validate([
            'employee_id' => 'sometimes|string|unique:employees,employee_id,'.$employee->id,
            'name' => 'sometimes|string|max:255',
            'department' => 'nullable|string|max:255',
            'team_id' => 'nullable|integer|exists:teams,id',
            'position' => 'nullable|string|max:255',
            'zk_user_id' => 'nullable|integer|unique:employees,zk_user_id,'.$employee->id,
            'email' => 'nullable|email|unique:employees,email,'.$employee->id,
            'phone' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:255',
            'joining_date' => 'nullable|date',
            'office_start_time' => 'nullable|date_format:H:i',
            'office_end_time' => 'nullable|date_format:H:i',
            'late_grace_minutes' => 'nullable|integer|min:0|max:180',
            'early_grace_minutes' => 'nullable|integer|min:0|max:180',
            'is_active' => 'sometimes|boolean',
            'login_email' => ['sometimes', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'temporary_password' => 'sometimes|string|min:6',
            'role_id' => 'sometimes|integer|exists:roles,id',
        ]);

        $employee->update(collect($validated)->except(['login_email', 'temporary_password', 'role_id'])->filter()->all());

        $accountData = $validated;

        if (isset($accountData['login_email'])) {
            $user->email = $accountData['login_email'];
        }

        $user->name = $employee->name;

        if (! empty($accountData['temporary_password'])) {
            $user->password = Hash::make($accountData['temporary_password']);
            $user->must_change_password = true;
        }

        if (isset($accountData['role_id'])) {
            $role = Role::findOrFail($accountData['role_id']);
            if (! $role->is_assignable || $role->name === User::ROLE_SUPER_ADMIN) {
                return response()->json([
                    'success' => false,
                    'message' => 'This role cannot be assigned',
                ], 422);
            }
            $user->role = $role->name;
            $user->role_id = $role->id;
            Role::clearPermissionCache($role->name);
        }

        $user->save();
        $user->load(['employee.team', 'roleRecord']);

        return response()->json([
            'success' => true,
            'data' => $this->formatUser($user),
            'message' => 'Employee account updated',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatUser(User $user): array
    {
        return array_merge($user->toAuthArray(), [
            'is_active' => $user->is_active,
            'must_change_password' => $user->must_change_password,
            'employee' => $user->employee ? new EmployeeResource($user->employee->load('team')) : null,
        ]);
    }
}
