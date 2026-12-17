<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable([
    'member_id', 'or_no', 'or_date', 'or_amount', 'hospital_name', 'description', 'remarks',
    'status', 'reviewer_id', 'approver_id', 'reject_reason', 'status_remarks',
    'submitted_at', 'reviewed_at', 'approved_at', 'rejected_at', 'paid_at',
    'is_voided', 'voided_at', 'voided_reason', 'voided_by',
])]
class Reimbursement extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_UNDER_REVIEW = 'under_review';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_FOR_PAYMENT = 'for_payment';
    public const STATUS_PAID = 'paid';

    /**
     * Terminal status for reimbursements recorded before the claim workflow
     * existed (legacy import). They already counted against the fund, have no
     * workflow steps left to take, and are never offered Submit/Review/Pay.
     */
    public const STATUS_LEGACY = 'legacy';

    /** Written to status_remarks on every legacy row (importer and backfill migration). */
    public const LEGACY_STATUS_REMARK = 'Imported from the legacy system before the claim workflow existed.';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SUBMITTED,
        self::STATUS_UNDER_REVIEW,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_FOR_PAYMENT,
        self::STATUS_PAID,
        self::STATUS_LEGACY,
    ];

    /**
     * Statuses that do NOT reduce the member's GHP fund balance: a draft has
     * not been submitted yet, and a rejected claim has been turned down, so
     * its amount goes back to the fund. Every other status (Submitted through
     * Paid, and Legacy) counts. See BenefitAccrualService::calculate().
     */
    public const STATUSES_NOT_COUNTED_AGAINST_FUND = [
        self::STATUS_DRAFT,
        self::STATUS_REJECTED,
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected function casts(): array
    {
        return [
            'or_date' => 'date',
            'or_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'paid_at' => 'datetime',
            'is_voided' => 'boolean',
            'voided_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function payment(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function scopeNotVoided(Builder $query): Builder
    {
        return $query->where('is_voided', false);
    }

    public function scopeCountingAgainstFund(Builder $query): Builder
    {
        return $query->whereNotIn('status', self::STATUSES_NOT_COUNTED_AGAINST_FUND);
    }

    public function statusLabel(?string $status = null): string
    {
        return match ($status ?? $this->status) {
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_SUBMITTED => 'Submitted',
            self::STATUS_UNDER_REVIEW => 'Under Review',
            self::STATUS_APPROVED => 'Approved',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_FOR_PAYMENT => 'For Payment',
            self::STATUS_PAID => 'Paid',
            self::STATUS_LEGACY => 'Imported',
            default => 'Unknown',
        };
    }

    public function canTransitionTo(string $targetStatus): bool
    {
        $allowed = match ($this->status) {
            self::STATUS_DRAFT => [self::STATUS_SUBMITTED],
            self::STATUS_SUBMITTED => [self::STATUS_UNDER_REVIEW],
            self::STATUS_UNDER_REVIEW => [self::STATUS_APPROVED, self::STATUS_REJECTED],
            self::STATUS_APPROVED => [self::STATUS_FOR_PAYMENT],
            self::STATUS_REJECTED => [self::STATUS_DRAFT, self::STATUS_SUBMITTED],
            self::STATUS_FOR_PAYMENT => [self::STATUS_PAID],
            default => [],
        };

        return in_array($targetStatus, $allowed, true);
    }

    public function transitionTo(string $status, ?User $actor = null, ?string $remarks = null): void
    {
        if (! $this->canTransitionTo($status)) {
            throw new \InvalidArgumentException("The reimbursement cannot transition from {$this->status} to {$status}.");
        }

        $this->status = $status;
        $this->status_remarks = $remarks ?? $this->status_remarks;

        switch ($status) {
            case self::STATUS_SUBMITTED:
                $this->submitted_at = now();
                break;
            case self::STATUS_UNDER_REVIEW:
                $this->reviewer_id = $actor?->id;
                $this->reviewed_at = now();
                break;
            case self::STATUS_APPROVED:
                $this->approver_id = $actor?->id;
                $this->approved_at = now();
                break;
            case self::STATUS_REJECTED:
                $this->reject_reason = $remarks ?? $this->reject_reason ?? 'Rejected';
                $this->rejected_at = now();
                break;
            case self::STATUS_PAID:
                $this->paid_at = now();
                break;
        }

        $this->save();
    }

    public function void(string $reason, ?User $by = null): void
    {
        $this->update([
            'is_voided' => true,
            'voided_at' => now(),
            'voided_reason' => $reason,
            'voided_by' => $by?->id,
        ]);
    }

    public function unvoid(): void
    {
        $this->update([
            'is_voided' => false,
            'voided_at' => null,
            'voided_reason' => null,
            'voided_by' => null,
        ]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('reimbursement')
            ->logOnly([
                'member_id', 'or_no', 'or_date', 'or_amount', 'hospital_name',
                'status', 'status_remarks', 'reject_reason', 'is_voided', 'voided_reason',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
