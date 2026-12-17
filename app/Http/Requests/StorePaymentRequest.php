<?php

namespace App\Http\Requests;

use App\Models\Reimbursement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;

class StorePaymentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (($this->input('payment_method') ?? null) === 'bank-transfer') {
            $this->merge(['payment_method' => 'bank_transfer']);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->canManageFinances() ?? false;
    }

    public function rules(): array
    {
        return [
            'payment_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999.99'],
            'payment_method' => ['required', 'string', 'in:cash,check,bank_transfer,gcash'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'check_number' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $validator->after(function ($validator) {
            $reimbursement = $this->route('reimbursement');

            if (! $reimbursement instanceof Reimbursement) {
                return;
            }

            $amount = (float) $this->input('amount', 0);

            if ($reimbursement->is_voided) {
                $validator->errors()->add('amount', 'This reimbursement is voided and cannot be paid.');
            }

            if ($reimbursement->status === Reimbursement::STATUS_PAID) {
                $validator->errors()->add('amount', 'This reimbursement has already been paid.');
            }

            if ($amount > (float) $reimbursement->or_amount) {
                $validator->errors()->add('amount', 'The payment amount cannot exceed the approved reimbursement amount.');
            }

            if ($reimbursement->payment()->exists()) {
                $validator->errors()->add('amount', 'A payment record already exists for this reimbursement.');
            }
        });
    }
}
