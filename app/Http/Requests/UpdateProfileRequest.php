<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasEmailRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    use HasEmailRule;

    /**
     * Unlike Store/UpdateUserRequest (admin-only), any authenticated user
     * may edit their own profile — this form never touches `role`.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', $this->emailRule(), 'max:255', Rule::unique('users', 'email')->ignore($this->user()?->id)],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
        ];
    }
}
