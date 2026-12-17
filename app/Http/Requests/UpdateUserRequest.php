<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasEmailRule;
use App\Models\User;
use App\Services\UserDuplicateChecker;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    use HasEmailRule;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', $this->emailRule(), 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => ['nullable', 'string', 'min:8'],
            'role' => ['required', 'in:'.implode(',', User::ROLES)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $user = $this->route('user');
            $user = $user instanceof User ? $user : User::find((int) $user);
            $ignoreId = $user?->id;
            $matches = app(UserDuplicateChecker::class)->findPotentialMatches((string) $this->input('name'), $ignoreId);

            if ($matches->isEmpty() || $this->boolean('duplicate_confirmation')) {
                return;
            }

            session()->flash('user_duplicate_matches', $matches->map(fn (User $match) => [
                'id' => $match->id,
                'name' => $match->name,
                'email' => $match->email,
                'user_code' => $match->user_code,
                'role' => $match->roleLabel(),
                'is_active' => $match->is_active,
            ])->all());

            $validator->errors()->add(
                'duplicate_name',
                'Possible duplicate user found. Review the existing account before continuing.'
            );
        });
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'This email address is already registered to another user.',
            'duplicate_name' => 'Possible duplicate user found. Review the existing account before continuing.',
        ];
    }
}
