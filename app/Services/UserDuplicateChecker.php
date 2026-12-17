<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class UserDuplicateChecker
{
    public function findPotentialMatches(string $name, ?int $ignoreId = null): Collection
    {
        $normalizedName = self::normalizeName($name);

        if ($normalizedName === '') {
            return new Collection;
        }

        return User::query()
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->whereRaw("LOWER(REPLACE(REPLACE(name, ' ', ''), '-', '')) = ?", [$normalizedName])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'user_code', 'is_active']);
    }

    public static function normalizeName(string $name): string
    {
        return strtolower((string) preg_replace('/[\s-]+/', '', trim($name)));
    }
}
