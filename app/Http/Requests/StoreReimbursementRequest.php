<?php

namespace App\Http\Requests;

use App\Models\Reimbursement;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreReimbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageClaims() ?? false;
    }

    public function rules(): array
    {
        return [
            'or_no' => ['nullable', 'string', 'max:100'],
            'or_date' => ['required', 'date'],
            'or_amount' => ['required', 'numeric', 'min:0.01'],
            'hospital_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'remarks' => ['nullable', 'string'],
        ];
    }

    /**
     * The duplicate-OR-number check (added 2026-09-22, see task.md) lives
     * here rather than as a Rule::unique() entry in rules(): that approach
     * silently never fired in testing. Rule::unique()->where($col, $value)
     * turns into whereNull($col) whenever $value is null
     * (vendor/laravel/framework .../Validation/Rules/Unique.php), and
     * resolving $this->route('member') at the point rules() builds its
     * array apparently didn't reliably give the bound Member in every
     * context here — so a null member_id silently made the "uniqueness"
     * check pass against a whereNull() query that can never match a
     * NOT NULL column, instead of throwing anything. Rather than keep
     * guessing why, this checks explicitly with a value this method
     * resolves directly and fails loudly (a thrown exception, not a
     * silently-passing validator) if the member truly can't be resolved,
     * so a real problem surfaces immediately instead of quietly disabling
     * the safeguard again.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $orNo = $this->input('or_no');

            if (blank($orNo)) {
                return;
            }

            $member = $this->route('member');
            abort_unless($member?->id, 500, 'StoreReimbursementRequest: route member could not be resolved for the OR-number uniqueness check.');

            $reimbursement = $this->route('reimbursement');

            $duplicateExists = Reimbursement::query()
                ->where('member_id', $member->id)
                ->where('or_no', $orNo)
                ->where('is_voided', false)
                ->when($reimbursement?->id, fn ($query, $id) => $query->where('id', '!=', $id))
                ->exists();

            if ($duplicateExists) {
                $validator->errors()->add(
                    'or_no',
                    'This OR number is already recorded for this member. If the earlier entry was a mistake, void it first, then re-enter this one.'
                );
            }
        });
    }
}
