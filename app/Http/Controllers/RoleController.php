<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function permissionsIndex()
    {
        $permissions = Permission::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Permission $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'display_name' => $p->display_name,
            ]);

        return response()->json([
            'success' => true,
            'data' => $permissions,
            'message' => 'Permissions retrieved',
        ]);
    }

    public function index()
    {
        $roles = Role::query()
            ->with('permissions')
            ->orderBy('is_super_admin', 'desc')
            ->orderBy('display_name')
            ->get()
            ->map(fn (Role $role) => $this->formatRole($role));

        return response()->json([
            'success' => true,
            'data' => $roles,
            'message' => 'Roles retrieved',
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:50|unique:roles,name|regex:/^[a-z0-9_]+$/',
            'display_name' => 'required|string|max:100',
            'description' => 'nullable|string|max:500',
            'permission_ids' => 'array',
            'permission_ids.*' => 'integer|exists:permissions,id',
        ]);

        $name = $validated['name'] ?? Str::slug($validated['display_name'], '_');

        if ($name === Role::SUPER_ADMIN_NAME) {
            return response()->json([
                'success' => false,
                'message' => 'Reserved role name',
            ], 422);
        }

        $role = Role::create([
            'name' => $name,
            'display_name' => $validated['display_name'],
            'description' => $validated['description'] ?? null,
            'is_system' => false,
            'is_super_admin' => false,
        ]);

        if (! empty($validated['permission_ids'])) {
            $role->permissions()->sync($validated['permission_ids']);
        }

        $role->load('permissions');
        $this->clearPermissionCache();

        return response()->json([
            'success' => true,
            'data' => $this->formatRole($role),
            'message' => 'Role created',
        ], 201);
    }

    public function update(Request $request, Role $role)
    {
        if ($role->is_super_admin) {
            return response()->json([
                'success' => false,
                'message' => 'Super Admin role cannot be modified',
            ], 422);
        }

        $validated = $request->validate([
            'display_name' => 'sometimes|string|max:100',
            'description' => 'nullable|string|max:500',
            'permission_ids' => 'sometimes|array',
            'permission_ids.*' => 'integer|exists:permissions,id',
        ]);

        $role->update(collect($validated)->only(['display_name', 'description'])->filter()->all());

        if (array_key_exists('permission_ids', $validated)) {
            $role->permissions()->sync($validated['permission_ids']);
        }

        $role->load('permissions');
        $this->clearPermissionCache();

        return response()->json([
            'success' => true,
            'data' => $this->formatRole($role->fresh()->load('permissions')),
            'message' => 'Role updated',
        ]);
    }

    public function destroy(Role $role)
    {
        if ($role->is_system || $role->is_super_admin) {
            return response()->json([
                'success' => false,
                'message' => 'System roles cannot be deleted',
            ], 422);
        }

        if (User::where('role', $role->name)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Role is assigned to users. Reassign them first.',
            ], 422);
        }

        $role->permissions()->detach();
        $role->delete();
        $this->clearPermissionCache();

        return response()->json([
            'success' => true,
            'message' => 'Role deleted',
        ]);
    }

    public function assignUserRole(Request $request, User $user)
    {
        if ($user->isSuperAdmin()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'role' => ['required', 'string', Rule::exists('roles', 'name')->where('is_super_admin', false)],
        ]);

        $user->role = $validated['role'];
        $user->save();
        $user->tokens()->delete();
        $user->load('employee.team');

        return response()->json([
            'success' => true,
            'data' => array_merge($user->toAuthArray(), [
                'is_active' => $user->is_active,
                'employee' => $user->employee,
            ]),
            'message' => 'Role assigned to user',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRole(Role $role): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'display_name' => $role->display_name,
            'description' => $role->description,
            'is_system' => $role->is_system,
            'is_super_admin' => $role->is_super_admin,
            'users_count' => User::where('role', $role->name)->count(),
            'permissions' => $role->permissions->map(fn (Permission $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'display_name' => $p->display_name,
            ]),
        ];
    }

    private function clearPermissionCache(): void
    {
        foreach (Role::pluck('name') as $name) {
            Cache::forget("user_permissions:{$name}");
        }
    }
}
