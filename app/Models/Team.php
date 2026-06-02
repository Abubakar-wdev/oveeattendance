<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'color',
        'team_lead_id',
    ];

    public function teamLead(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'team_lead_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function calendarDays(): HasMany
    {
        return $this->hasMany(Holiday::class);
    }

    public function officeSchedules(): HasMany
    {
        return $this->hasMany(OfficeSchedule::class);
    }
}
