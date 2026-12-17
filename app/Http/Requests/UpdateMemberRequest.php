<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasEmailRule;
use App\Models\Department;
use App\Models\Division;
use App\Models\Member;
use App\Services\MemberDuplicateChecker;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMemberRequest extends FormRequest
{
    use HasEmailRule;

    public function authorize(): bool
    {
        return $this->user()?->canManageMemberRecords() ?? false;
    }

    public function rules(): array
    {
        $member = $this->route('member');

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('members', 'code')->ignore($member?->id)],
            'email' => ['nullable', 'sometimes', $this->emailRule(), 'max:255', Rule::unique('members', 'email')->ignore($member?->id)],
            'member_type' => ['required', 'in:0,1'],
            'last_name' => ['required', 'string', 'max:255'],
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'birthdate' => ['nullable', 'date'],
            'civil_status' => ['nullable', 'in:0,1'],
            'apply_date' => ['nullable', 'date'],
            'deduction_start_date' => ['nullable', 'date'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'department_id' => [
                'nullable',
                Rule::exists('departments', 'id')->where(fn ($query) => $query->where('division_id', $this->input('division_id'))),
            ],
            'old_code' => ['nullable', 'string', 'max:50'],
            // Deliberately NOT validated here. Activation/deactivation is a
            // dedicated, admin-only workflow (see UpdateMemberStatusRequest /
            // MemberController::updateStatus()) that requires a
            // resignation_date on deactivate. Because FormRequest::validated()
            // only ever returns keys present in rules(), 'is_active' can never
            // appear in this request's validated data, no matter what a
            // caller sends (including a raw is_active=true/false HTTP
            // request) — this is the backend enforcement point, not just a
            // hidden UI field.
            'remarks' => ['nullable', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $divisionId = $this->input('division_id');
            $departmentId = $this->input('department_id');
            $memberType = $this->input('member_type');

            if ($divisionId !== null && $divisionId !== '' && $memberType !== null && $memberType !== '') {
                $division = Division::query()->find($divisionId);

                if ($division !== null && (int) $division->member_type !== (int) $memberType) {
                    $validator->errors()->add('division_id', 'The selected division does not match the member type.');
                }
            }

            if ($departmentId !== null && $departmentId !== '') {
                $department = Department::query()->find($departmentId);

                if ($department !== null) {
                    if ($divisionId !== null && $divisionId !== '' && (int) ($department->division_id ?? 0) !== (int) $divisionId) {
                        $validator->errors()->add('department_id', 'The selected department does not belong to the chosen division.');
                    }

                    if ($divisionId === null || $divisionId === '') {
                        $validator->errors()->add('division_id', 'A department requires a valid division selection.');
                    }
                }
            }
        });

        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $member = $this->route('member');
            $member = $member instanceof Member ? $member : Member::find((int) $member);
            $ignoreId = $member?->id;
            $matches = app(MemberDuplicateChecker::class)->findPotentialMatches([
                'first_name' => $this->input('first_name'),
                'last_name' => $this->input('last_name'),
                'birthdate' => $this->input('birthdate'),
            ], $ignoreId);

            if ($matches->isEmpty() || $this->boolean('duplicate_confirmation')) {
                return;
            }

            session()->flash('member_duplicate_matches', $matches->map(fn ($match) => [
                'id' => $match->id,
                'code' => $match->code,
                'name' => $match->full_name,
                'birthdate' => $match->birthdate?->format('F d, Y'),
                'department' => $match->department?->name,
                'is_active' => $match->is_active,
                'match_type' => $match->duplicate_match_type,
            ])->all());

            $validator->errors()->add(
                'duplicate_match',
                'Possible duplicate member found. Review the existing record before continuing.'
            );
        });
    }

    public function messages(): array
    {
        return [
            'code.unique' => 'Duplicate — update blocked. A member with this Member code already exists.',
            'duplicate_match' => 'Possible duplicate member found. Review the existing record before continuing.',
        ];
    }
}
