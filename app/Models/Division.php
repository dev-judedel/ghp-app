<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['member_type', 'name'])]
class Division extends Model
{
    use HasFactory, LogsActivity;

    protected function casts(): array
    {
        return [
            'member_type' => 'integer',
        ];
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function benefitPeriods(): HasMany
    {
        return $this->hasMany(BenefitPeriod::class);
    }

    /**
     * A division is only safe to delete when nothing refers to it. The
     * foreign keys on members/departments/benefit_periods are nullOnDelete,
     * so the database would silently detach them (and blank the division on
     * historical benefit periods) rather than refuse — the app has to refuse.
     * Soft-deleted members count: they still hold the reference.
     */
    public function isInUse(): bool
    {
        return $this->members()->withTrashed()->exists()
            || $this->departments()->exists()
            || $this->benefitPeriods()->exists();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('division')
            ->logOnly(['member_type', 'name'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
