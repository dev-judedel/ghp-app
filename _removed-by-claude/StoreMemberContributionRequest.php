<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMemberContributionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageFinances() ?? false;
    }

    public function rules(): array
    {
        $memberId = $this->route('member')?->id;

        return [
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999.99'],
            // Optional: when omitted the controller uses the existing
            // BenefitAccrualService::contributionTier() (75 / 100).
            'contribution_tier' => ['nullable', 'integer', 'in:75,100'],
            'contribution_date' => ['required', 'date', 'before_or_equal:today'],
            'reference_no' => [
                'nullable', 'string', 'max:100',
                // The table has unique(member_id, reference_no); catch it here
                // so a duplicate is a validation message, not a database error.
                Rule::unique('member_contributions', 'reference_no')->where('member_id', $memberId),
            ],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'reference_no.unique' => 'A contribution with this reference number is already recorded for this member.',
            'contribution_date.before_or_equal' => 'The contribution date cannot be in the future.',
        ];
    }
}
