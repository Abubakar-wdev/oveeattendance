<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RoleManagementController extends Controller
{
    public function permissionsIndex()
    {
        $permissions = Permission::query()->orderBy('name')->get();

        return response()->json([
            'success' => true,
            'data' => $permissions,
            'message' => 'Permissions retrieved',
        ]);
    }

    public function rolesIndex()
    {
        $roles = Role::query()
            ->with('permissions:id,name,display_name')
            ->orderBy('is_system', 'desc')
            ->orderBy('display_name')
            ->get()
            ->map(fn (Role $role) => $this->formatRole($role));

        return response()->json([
            'success' => true,
            'data' => $roles,
            'message' => 'Roles retrieved',
        ]);
    }

    public function storeRole(Request $request)
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:50|unique:roles,name|regex:/^[a-z0-9_]+$/',
            'display_name' => 'required|string|max:100',
            'description' => 'nullable|string|max:500',
            'permission_ids' => 'array',
            'permission_ids.*' => 'integer|exists:permissions,id',
        ]);

        $name = $validated['name'] ?? Str::slug($validated['display_name'], '_');

        if (Role::where('name', $name)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Role name already exists',
            ], 422);
        }

        if (in_array($name, [User::ROLE_SUPER_ADMIN, 'superadmin'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Reserved role name',
            ], 422);
        }

        $role = DB::transaction(function () use ($validated, $name) {
            $role = Role::create([
                'name' => $name,
                'display_name' => $validated['display_name'],
                'description' => $validated['description'] ?? null,
                'is_system' => false,
                'is_assignable' => true,
            ]);

            if (! empty($validated['permission_ids'])) {
                $role->permissions()->sync($validated['permission_ids']);
            }

            return $role;
        });

        Role::clearPermissionCache($role->name);

        return response()->json([
            'success' => true,
            'data' => $this->formatRole($role->load('permissions')),
            'message' => 'Role created',
        ], 201);
    }

    public function updateRole(Request $request, Role $role)
    {
        if ($role->name === User::ROLE_SUPER_ADMIN) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'display_name' => 'sometimes|string|max:100',
            'description' => 'nullable|string|max:500',
            'permission_ids' => 'sometimes|array',
            'permission_ids.*' => 'integer|exists:permissions,id',
            'is_assignable' => 'sometimes|boolean',
        ]);

        DB::transaction(function () use ($role, $validated) {
            $role->update(collect($validated)->only(['display_name', 'description', 'is_assignable'])->filter()->all());

            if (array_key_exists('permission_ids', $validated)) {
                $role->permissions()->sync($validated['permission_ids']);
            }
        });

        Role::clearPermissionCache($role->name);

        return response()->json([
            'success' => true,
            'data' => $this->formatRole($role->fresh()->load('permissions')),
            'message' => 'Role updated',
        ]);
    }

    public function destroyRole(Role $role)
    {
        if ($role->is_system || $role->name === User::ROLE_SUPER_ADMIN) {
            return response()->json([
                'success' => false,
                'message' => 'System roles cannot be deleted',
            ], 422);
        }

        if (User::where('role_id', $role->id)->orWhere('role', $role->name)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Role is assigned to users. Reassign them first.',
            ], 422);
        }

        $name = $role->name;
        $role->delete();
        Role::clearPermissionCache($name);

        return response()->json([
            'success' => true,
            'message' => 'Role deleted',
        ]);
    }

    public function assignableRoles()
    {
        $roles = Role::query()
            ->where('is_assignable', true)
            ->where('name', '!=', User::ROLE_SUPER_ADMIN)
            ->orderBy('display_name')
            ->get(['id', 'name', 'display_name', 'description', 'is_system']);

        return response()->json([
            'success' => true,
            'data' => $roles,
            'message' => 'Assignable roles retrieved',
        ]);
    }

    public function assignUserRole(Request $request, User $user)
    {
        if ($user->isSuperAdmin()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'role_id' => 'required|integer|exists:roles,id',
        ]);

        $role = Role::findOrFail($validated['role_id']);

        if (! $role->is_assignable || $role->name === User::ROLE_SUPER_ADMIN) {
            return response()->json([
                'success' => false,
                'message' => 'This role cannot be assigned',
            ], 422);
        }

        $user->assignRole($role);

        return response()->json([
            'success' => true,
            'data' => $user->fresh(['employee.team', 'roleRecord'])->toAuthArray(),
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
            'is_assignable' => $role->is_assignable,
            'users_count' => User::where('role_id', $role->id)->orWhere('role', $role->name)->count(),
            'permissions' => $role->relationLoaded('permissions')
                ? $role->permissions->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'display_name' => $p->display_name,
                ])
                : [],
            'permission_ids' => $role->permissions->pluck('id'),
        ];
    }
}
