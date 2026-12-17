<?php

namespace App\Http\Requests;

use App\Models\Division;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDivisionRequest extends FormRequest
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
        $division = $this->route('division');
        $ignoreId = $division instanceof Division ? $division->id : $division;

        return [
            'name' => [
                'required', 'string', 'max:255',
                // See StoreDivisionRequest for why this is a closure.
                function (string $attribute, mixed $value, Closure $fail) use ($ignoreId): void {
                    $exists = Division::query()
                        ->where('member_type', (int) $this->input('member_type'))
                        ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $value)])
                        ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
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
