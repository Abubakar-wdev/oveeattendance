<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Holiday extends Model
{
    use HasFactory;

    public const TYPE_PUBLIC_HOLIDAY = 'public_holiday';

    public const TYPE_WORK_FROM_HOME = 'work_from_home';

    public const TYPE_EXTRA_WORKING = 'extra_working';

    protected $fillable = [
        'date',
        'type',
        'name',
        'team_id',
        'employee_id',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function scopePublicHoliday(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_PUBLIC_HOLIDAY);
    }

    public function scopeWorkFromHome(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_WORK_FROM_HOME);
    }

    public function scopeExtraWorking(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_EXTRA_WORKING);
    }

    public function scopeCompanyWide(Builder $query): Builder
    {
        return $query->whereNull('team_id')->whereNull('employee_id');
    }
}
