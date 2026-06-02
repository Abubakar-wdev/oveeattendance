<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'employee_id',
        'zk_user_id',
        'date',
        'check_in',
        'check_out',
        'status',
        'status_manual',
        'times_manual',
        'work_hours',
        'is_late',
        'late_minutes',
        'is_early_departure',
        'early_departure_minutes',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'date' => 'date',
        'check_in' => 'datetime',
        'check_out' => 'datetime',
        'is_late' => 'boolean',
        'is_early_departure' => 'boolean',
        'status_manual' => 'boolean',
        'times_manual' => 'boolean',
    ];

    /**
     * Get the employee for the attendance record.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Scope a query to filter by date.
     */
    public function scopeForDate($query, $date)
    {
        return $query->whereDate('date', $date);
    }

    /**
     * Scope a query to filter by month (YYYY-MM format).
     */
    public function scopeForMonth($query, $month)
    {
        return $query->whereRaw("DATE_FORMAT(date, '%Y-%m') = ?", [$month]);
    }
}
