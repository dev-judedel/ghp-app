<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable([
    'reimbursement_id', 'amount', 'payment_date', 'payment_method', 'payment_reference',
    'check_number', 'remarks', 'processed_by',
])]
class Payment extends Model
{
    use HasFactory, LogsActivity;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_date' => 'date',
        ];
    }

    public function reimbursement(): BelongsTo
    {
        return $this->belongsTo(Reimbursement::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * Payments are financial records, so every one is written to the shared
     * activity log (the reimbursement's own status change is logged
     * separately by Reimbursement).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('payment')
            ->logOnly([
                'reimbursement_id', 'amount', 'payment_date', 'payment_method',
                'payment_reference', 'check_number', 'processed_by',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
