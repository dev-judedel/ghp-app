<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole([\App\Models\User::ROLE_RECORDS_STAFF]) ?? false;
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
            // departments.name is unique across the whole table (DB-level
            // unique index), so that's the scope enforced here too.
            'name' => ['required', 'string', 'max:255', 'unique:departments,name'],
            // A real division_id chosen from a select — a typo can no longer
            // silently create a new Division.
            'division_id' => ['required', 'integer', 'exists:divisions,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'A department with this name already exists.',
            'division_id.required' => 'Please choose a division for this department.',
            'division_id.exists' => 'The selected division does not exist.',
        ];
    }
}
