<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Role extends Model
{
    protected $fillable = [
        'name',
        'display_name',
        'description',
        'is_system',
        'is_assignable',
    ];

    protected $casts = [
        'is_system' => 'boolean',
        'is_assignable' => 'boolean',
    ];

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public static function clearPermissionCache(?string $roleName = null): void
    {
        if ($roleName) {
            Cache::forget("user_permissions:{$roleName}");

            return;
        }

        foreach (static::query()->pluck('name') as $name) {
            Cache::forget("user_permissions:{$name}");
        }
    }
}
