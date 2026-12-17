<?php

namespace App\Http\Requests;

use App\Models\Department;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDepartmentRequest extends FormRequest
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
        $department = $this->route('department');

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('departments', 'name')->ignore($department?->id)],
            // Required, except for legacy departments that were never given a
            // division: those can still be renamed while staying unassigned.
            'division_id' => [
                $department?->division_id === null ? 'nullable' : 'required',
                'integer',
                'exists:divisions,id',
            ],
            'move_members' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Members carry their own division_id, and member validation requires a
     * member's department to belong to the member's division. So moving a
     * department to another division would leave its members inconsistent
     * (their next edit would fail validation). The move is therefore only
     * allowed when every assigned member already sits in the target division,
     * or when the user explicitly ticks "also move the members".
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $department = $this->route('department');

            if (! $department instanceof Department || ! $this->filled('division_id')) {
                return;
            }

            $newDivisionId = (int) $this->input('division_id');

            if ($department->division_id !== null && (int) $department->division_id === $newDivisionId) {
                return;
            }

            if ($this->boolean('move_members')) {
                return;
            }

            $mismatched = $department->members()->withTrashed()
                ->where(fn ($query) => $query->whereNull('division_id')->orWhere('division_id', '!=', $newDivisionId))
                ->count();

            if ($mismatched > 0) {
                $validator->errors()->add(
                    'division_id',
                    "This department has {$mismatched} member(s) who are not in the selected division. "
                    .'Tick "Also move the assigned members" to move them together with the department, or reassign those members first.'
                );
            }
        });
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
