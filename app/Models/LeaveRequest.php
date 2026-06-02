<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    public const STATUS_PENDING_TEAM_LEAD = 'pending_team_lead';

    public const STATUS_PENDING_SUPER_ADMIN = 'pending_super_admin';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const TYPE_CASUAL = 'casual';

    public const TYPE_SICK = 'sick';

    public const TYPE_ANNUAL = 'annual';

    public const TYPE_UNPAID = 'unpaid';

    protected $fillable = [
        'employee_id',
        'team_id',
        'leave_type',
        'start_date',
        'end_date',
        'reason',
        'status',
        'team_lead_reviewed_by',
        'team_lead_reviewed_at',
        'team_lead_comment',
        'super_admin_reviewed_by',
        'super_admin_reviewed_at',
        'super_admin_comment',
        'rejected_by_stage',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'team_lead_reviewed_at' => 'datetime',
        'super_admin_reviewed_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function teamLeadReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'team_lead_reviewed_by');
    }

    public function superAdminReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'super_admin_reviewed_by');
    }

    public function scopePendingTeamLead(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING_TEAM_LEAD);
    }

    public function scopePendingSuperAdmin(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING_SUPER_ADMIN);
    }

    /**
     * @return list<string>
     */
    public static function leaveTypes(): array
    {
        return [
            self::TYPE_CASUAL,
            self::TYPE_SICK,
            self::TYPE_ANNUAL,
            self::TYPE_UNPAID,
        ];
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING_TEAM_LEAD => 'Pending team lead recommendation',
            self::STATUS_PENDING_SUPER_ADMIN => 'Pending final approval',
            self::STATUS_APPROVED => 'Approved',
            self::STATUS_REJECTED => $this->rejected_by_stage === 'team_lead'
                ? 'Rejected by team lead'
                : ($this->rejected_by_stage === 'super_admin' ? 'Rejected by super admin' : 'Rejected'),
            default => $this->status,
        };
    }
}
