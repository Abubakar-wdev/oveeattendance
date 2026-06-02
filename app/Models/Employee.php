<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Employee extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'employee_id',
        'name',
        'department',
        'team_id',
        'position',
        'zk_user_id',
        'email',
        'phone',
        'location',
        'joining_date',
        'office_start_time',
        'office_end_time',
        'late_grace_minutes',
        'early_grace_minutes',
        'is_active',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'joining_date' => 'date',
        'late_grace_minutes' => 'integer',
        'early_grace_minutes' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Get the attendances for the employee.
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function teamsLed(): HasMany
    {
        return $this->hasMany(Team::class, 'team_lead_id');
    }

    /**
     * Scope a query to only include active employees.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to search by name or department.
     */
    public function scopeSearch($query, $searchTerm)
    {
        return $query->where('name', 'like', "%{$searchTerm}%")
            ->orWhere('department', 'like', "%{$searchTerm}%")
            ->orWhere('employee_id', 'like', "%{$searchTerm}%");
    }
}
