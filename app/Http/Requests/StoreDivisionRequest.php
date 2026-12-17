<?php

namespace App\Http\Requests;

use App\Models\Division;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreDivisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageMemberRecords() ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:255',
                // Same scope as the table's unique(member_type, name) index —
                // "Operations" may exist once for Employees and once for
                // Agents — but case-insensitive so "operations" is caught too.
                // (The previous rule filtered on a deleted_at column that the
                // divisions table doesn't have, which errored on every save.)
                function (string $attribute, mixed $value, Closure $fail): void {
                    $exists = Division::query()
                        ->where('member_type', (int) $this->input('member_type'))
                        ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $value)])
                        ->exists();

                    if ($exists) {
                        $fail('A division with this name already exists for this member type.');
                    }
                },
            ],
            'member_type' => ['required', 'integer', 'in:0,1'],
        ];
    }
}
