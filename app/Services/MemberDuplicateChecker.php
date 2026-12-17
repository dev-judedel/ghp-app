<?php

namespace App\Services;

use App\Models\Member;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class MemberDuplicateChecker
{
    public function findPotentialMatches(array $attributes, ?int $ignoreId = null): Collection
    {
        $firstName = self::normalizeName((string) ($attributes['first_name'] ?? ''));
        $lastName = self::normalizeName((string) ($attributes['last_name'] ?? ''));

        if ($firstName === '' || $lastName === '') {
            return new Collection;
        }

        return Member::query()
            ->with('department')
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->whereRaw("LOWER(REPLACE(REPLACE(first_name, ' ', ''), '-', '')) = ?", [$firstName])
            ->whereRaw("LOWER(REPLACE(REPLACE(last_name, ' ', ''), '-', '')) = ?", [$lastName])
            ->get()
            ->map(function (Member $member) use ($attributes): ?Member {
                $member->setAttribute('duplicate_match_type', $this->sameBirthdate($member, $attributes)
                    ? 'same_name_birthdate'
                    : 'same_name');

                return $member;
            });
    }

    public static function normalizeName(string $value): string
    {
        return strtolower((string) preg_replace('/[\s-]+/', '', trim($value)));
    }

    private function sameBirthdate(Member $member, array $attributes): bool
    {
        if (empty($attributes['birthdate']) || ! $member->birthdate) {
            return false;
        }

        try {
            $birthdate = Carbon::parse((string) $attributes['birthdate'])->toDateString();
        } catch (\Throwable) {
            return false;
        }

        return $member->birthdate->toDateString() === $birthdate;
    }
}
