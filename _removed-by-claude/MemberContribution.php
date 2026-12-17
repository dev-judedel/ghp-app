<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Append-only ledger of contributions actually received from a member.
 * There is deliberately no update/delete route: a mistaken entry is a
 * financial-record correction and needs an explicit, separate decision.
 */
#[Fillable([
    'member_id', 'benefit_period_id', 'amount', 'contribution_tier',
    'contribution_date', 'reference_no', 'recorded_by', 'remarks',
])]
class MemberContribution extends Model
{
    use HasFactory, LogsActivity;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'contribution_date' => 'date',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function benefitPeriod(): BelongsTo
    {
        return $this->belongsTo(BenefitPeriod::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('contribution')
            ->logOnly([
                'member_id', 'benefit_period_id', 'amount', 'contribution_tier',
                'contribution_date', 'reference_no', 'recorded_by',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
