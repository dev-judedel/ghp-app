<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['member_id', 'name', 'relation', 'birthdate'])]
class Dependent extends Model
{
    use HasFactory, LogsActivity;

    /** The relation value used for a member's spouse (also offered in the dependent form's suggestions). */
    public const RELATION_SPOUSE = 'Spouse';

    /**
     * The dependents table stores one free-text `name`, so a name collected as
     * separate parts (e.g. the spouse section of the Add Member form) is
     * joined in natural reading order, skipping blank parts.
     */
    public static function composeName(?string $first, ?string $middle, ?string $last, ?string $suffix = null): string
    {
        return collect([$first, $middle, $last, $suffix])
            ->map(fn ($part) => trim((string) $part))
            ->filter()
            ->implode(' ');
    }

    /**
     * Keywords that trigger the age-21 eligibility cutoff in the legacy
     * system. Matched case-insensitively against a substring of `relation`,
     * not an exact match — the live data contains free-text variants like
     * 'Daugther'/'Dauther' (typos), 'Anak' (Tagalog for child), and phrases
     * like 'Son - 2nd Child' / 'Youngest Daughter'. The legacy code's exact
     * match silently treated ALL of these as always-eligible regardless of
     * age, which reads as a data-handling gap rather than a policy — same
     * reasoning as the accrual cutoff reinterpretation in
     * BenefitAccrualService. Still flagged for a business-owner decision
     * (migration analysis doc §2.3) on whether e.g. 'Grandson' should also
     * count — this list only covers the variants seen in the live dump.
     */
    private const CHILD_RELATION_KEYWORDS = ['son', 'daughter', 'daugther', 'dauther', 'child', 'anak'];

    protected function casts(): array
    {
        return [
            'birthdate' => 'date',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    protected function age(): Attribute
    {
        return Attribute::get(fn () => $this->birthdate?->age);
    }

    /**
     * Mirrors the legacy eligibility rule: non-child dependents are always
     * eligible; child-relation dependents are eligible only under age 21.
     *
     * FIX (was exact-match against ['Son', 'Daughter', 'Child']): that missed
     * every real-world variant in the live data — typos ('Daugther'),
     * Tagalog ('Anak'), and qualified phrases ('Son - 2nd Child', 'Youngest
     * Daughter') — silently letting those dependents count as always-eligible
     * with no age cutoff at all. Now matched by keyword substring instead of
     * exact string, so a child dependent recorded under any of these forms
     * is actually subject to the age-21 rule.
     */
    protected function isEligible(): Attribute
    {
        return Attribute::get(function () {
            $relation = strtolower(trim((string) $this->relation));

            $isChildRelation = collect(self::CHILD_RELATION_KEYWORDS)
                ->contains(fn (string $keyword) => str_contains($relation, $keyword));

            if (! $isChildRelation) {
                return true;
            }

            return $this->age !== null && $this->age < 21;
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('dependent')
            ->logOnly(['member_id', 'name', 'relation', 'birthdate'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
