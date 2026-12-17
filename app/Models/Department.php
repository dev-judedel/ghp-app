<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'division_id'])]
class Department extends Model
{
    use HasFactory;

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /**
     * A department is only safe to delete when no member refers to it.
     * members.department_id is a nullOnDelete foreign key, so the database
     * would silently unassign them rather than refuse — the app has to
     * refuse. Soft-deleted members count: they still hold the reference.
     */
    public function isInUse(): bool
    {
        return $this->members()->withTrashed()->exists();
    }
}
