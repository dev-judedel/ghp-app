<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDependentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageClaims() ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'relation' => ['required', 'string', 'max:100'],
            'birthdate' => ['nullable', 'date'],
        ];
    }

    public function withValidator(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $validator->after(function (\Illuminate\Contracts\Validation\Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $member = $this->route('member');
            if (! $member instanceof \App\Models\Member) {
                return;
            }

            $dependent = $this->route('dependent');
            $ignoreId = $dependent instanceof \App\Models\Dependent ? $dependent->id : null;

            $name = trim((string) $this->input('name'));
            $relation = trim((string) $this->input('relation'));
            $birthdate = trim((string) $this->input('birthdate'));

            if ($name === '' || $relation === '') {
                return;
            }

            $duplicate = $member->dependents()
                ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->whereRaw('LOWER(relation) = ?', [mb_strtolower($relation)])
                ->when($birthdate !== '', fn ($query) => $query->whereDate('birthdate', $birthdate))
                ->exists();

            if ($duplicate) {
                $validator->errors()->add('name', 'This dependent already exists for this member. Review the record before creating another copy.');
            }
        });
    }
}
