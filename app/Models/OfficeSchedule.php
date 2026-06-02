<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfficeSchedule extends Model
{
    public const COMPANY_SCOPE_KEY = 0;

    protected static function booted(): void
    {
        static::saving(function (OfficeSchedule $schedule) {
            $schedule->scope_key = $schedule->team_id ?? self::COMPANY_SCOPE_KEY;
        });
    }
    public const DAYS = [
        0 => 'Sunday',
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
    ];

    protected $fillable = [
        'team_id',
        'scope_key',
        'day_of_week',
        'is_working_day',
        'start_time',
        'end_time',
    ];

    protected $casts = [
        'team_id' => 'integer',
        'scope_key' => 'integer',
        'day_of_week' => 'integer',
        'is_working_day' => 'boolean',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
