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

class StoreMemberRequest extends FormRequest
{
    use HasEmailRule;

    public function authorize(): bool
    {
        return $this->user()?->canManageMemberRecords() ?? false;
    }

    public function rules(): array
    {
        // Spouse fields only apply to a Married member. exclude_unless drops
        // them from validation AND from validated() otherwise, so a stale or
        // hand-crafted spouse payload on a Single member is simply ignored.
        $whenMarried = 'exclude_unless:civil_status,'.Member::CIVIL_STATUS_MARRIED;

        return [
            'code' => ['nullable', 'string', 'max:50', 'unique:members,code'],
            'email' => ['required', $this->emailRule(), 'max:255', 'unique:members,email'],
            'member_type' => ['required', 'in:0,1'],
            'last_name' => ['required', 'string', 'max:255'],
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'birthdate' => ['nullable', 'date'],
            'civil_status' => ['nullable', 'in:0,1'],
            'apply_date' => ['nullable', 'date'],
            'deduction_start_date' => ['nullable', 'date'],
            'ghp_amount' => ['required', 'numeric', 'min:0'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'department_id' => [
                'nullable',
                Rule::exists('departments', 'id')->where(fn ($query) => $query->where('division_id', $this->input('division_id'))),
            ],
            'old_code' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
            'remarks' => ['nullable', 'string'],

            // Spouse (becomes a Dependent with relation "Spouse"). Name parts are
            // capped so the combined name always fits dependents.name (255).
            // Birthdate is optional, matching StoreDependentRequest.
            'spouse.first_name' => [$whenMarried, 'required', 'string', 'max:100'],
            'spouse.middle_name' => [$whenMarried, 'nullable', 'string', 'max:100'],
            'spouse.last_name' => [$whenMarried, 'required', 'string', 'max:100'],
            'spouse.suffix' => [$whenMarried, 'nullable', 'string', 'max:20'],
            'spouse.birthdate' => [$whenMarried, 'nullable', 'date', 'before_or_equal:today'],
        ];
    }

    private function isMarried(): bool
    {
        return (string) $this->input('civil_status') === (string) Member::CIVIL_STATUS_MARRIED;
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

        // A spouse cannot be the member themself: same name and same birthdate.
        // Reuses the member duplicate checker's name normalisation.
        $validator->after(function (Validator $validator): void {
            if (! $this->isMarried() || $validator->errors()->isNotEmpty()) {
                return;
            }

            $spouse = (array) $this->input('spouse', []);
            $sameName = MemberDuplicateChecker::normalizeName((string) ($spouse['first_name'] ?? '')) === MemberDuplicateChecker::normalizeName((string) $this->input('first_name'))
                && MemberDuplicateChecker::normalizeName((string) ($spouse['last_name'] ?? '')) === MemberDuplicateChecker::normalizeName((string) $this->input('last_name'));

            if (! $sameName || empty($spouse['birthdate']) || empty($this->input('birthdate'))) {
                return;
            }

            try {
                $sameBirthdate = \Carbon\Carbon::parse((string) $spouse['birthdate'])->toDateString()
                    === \Carbon\Carbon::parse((string) $this->input('birthdate'))->toDateString();
            } catch (\Throwable) {
                return;
            }

            if ($sameBirthdate) {
                $validator->errors()->add('spouse.first_name', 'The spouse cannot have the same name and birthdate as the member.');
            }
        });

        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $matches = app(MemberDuplicateChecker::class)->findPotentialMatches([
                'first_name' => $this->input('first_name'),
                'last_name' => $this->input('last_name'),
                'birthdate' => $this->input('birthdate'),
            ]);

            if ($matches->isEmpty() || $this->boolean('duplicate_confirmation')) {
                return;
            }

            session()->flash('member_duplicate_matches', $matches->map(fn ($member) => [
                'id' => $member->id,
                'code' => $member->code,
                'name' => $member->full_name,
                'birthdate' => $member->birthdate?->format('F d, Y'),
                'department' => $member->department?->name,
                'is_active' => $member->is_active,
                'match_type' => $member->duplicate_match_type,
            ])->all());

            $validator->errors()->add(
                'duplicate_match',
                'Possible duplicate member found. Review the existing record before continuing.'
            );
        });
    }

    public function attributes(): array
    {
        return [
            'spouse.first_name' => 'spouse first name',
            'spouse.middle_name' => 'spouse middle name',
            'spouse.last_name' => 'spouse last name',
            'spouse.suffix' => 'spouse suffix',
            'spouse.birthdate' => 'spouse birthdate',
        ];
    }

    public function messages(): array
    {
        return [
            'code.unique' => 'Duplicate — creation blocked. A member with this Member code already exists. Please verify the information before creating another record.',
            'duplicate_match' => 'Possible duplicate member found. Review the existing record before continuing.',
        ];
    }
}
