<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_TEAM_LEAD = 'team_lead';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'role_id',
        'employee_id',
        'is_active',
        'must_change_password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_active' => 'boolean',
        'must_change_password' => 'boolean',
    ];

    protected $with = [
        'employee.team',
        'roleRecord',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function roleRecord(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    /** Sub-admin: staff account without employee link (not super admin). */
    public function isSubAdmin(): bool
    {
        return ! $this->isSuperAdmin()
            && $this->employee_id === null
            && $this->role !== 'employee';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isHr(): bool
    {
        return $this->role === 'hr';
    }

    public function isEmployee(): bool
    {
        return $this->employee_id !== null;
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($permission, $this->permissionNames(), true);
    }

    /**
     * @return list<string>
     */
    public function permissionNames(): array
    {
        if ($this->isSuperAdmin()) {
            return Permission::query()->pluck('name')->all();
        }

        return Cache::remember(
            "user_permissions:{$this->role}",
            3600,
            fn () => Role::query()
                ->where('name', $this->role)
                ->first()
                ?->permissions()
                ->pluck('name')
                ->all() ?? []
        );
    }

    public function assignRole(Role $role): void
    {
        $this->role = $role->name;
        $this->role_id = $role->id;
        $this->save();
        Role::clearPermissionCache($role->name);
    }

    /**
     * @return array<string, mixed>
     */
    public function toAuthArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'role_id' => $this->role_id,
            'role_display_name' => $this->roleRecord?->display_name,
            'employee_id' => $this->employee_id,
            'is_super_admin' => $this->isSuperAdmin(),
            'is_sub_admin' => $this->isSubAdmin(),
            'permissions' => $this->permissionNames(),
            'must_change_password' => $this->must_change_password,
        ];
    }
}
