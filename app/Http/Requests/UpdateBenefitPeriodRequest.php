<?php

namespace App\Http\Requests;

use App\Models\BenefitPeriod;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBenefitPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after:from_date'],
            'ghp_amount' => ['required', 'numeric', 'min:0'],
            'ghp_used' => ['required', 'numeric', 'min:0'],
            'ghp_available' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function withValidator(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $validator->after(function (\Illuminate\Contracts\Validation\Validator $validator): void {
            $benefitPeriod = $this->route('benefitPeriod');
            $memberId = $benefitPeriod?->member_id ?? $this->input('member_id');
            $from = $this->input('from_date');
            $to = $this->input('to_date');

            if (! is_string($from) || ! is_string($to) || $memberId === null || $memberId === '') {
                return;
            }

            $overlap = BenefitPeriod::query()
                ->where('member_id', $memberId)
                ->when($benefitPeriod instanceof BenefitPeriod, fn ($query) => $query->whereKeyNot($benefitPeriod->getKey()))
                ->whereDate('from_date', '<=', $to)
                ->whereDate('to_date', '>=', $from)
                ->exists();

            if ($overlap) {
                $validator->errors()->add('to_date', 'This benefit period overlaps another period for the same member.');
            }
        });
    }
}
