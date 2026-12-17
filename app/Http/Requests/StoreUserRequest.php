<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasEmailRule;
use App\Models\User;
use App\Services\UserDuplicateChecker;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    use HasEmailRule;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', $this->emailRule(), 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'in:'.implode(',', User::ROLES)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $matches = app(UserDuplicateChecker::class)->findPotentialMatches((string) $this->input('name'));

            if ($matches->isEmpty() || $this->boolean('duplicate_confirmation')) {
                return;
            }

            session()->flash('user_duplicate_matches', $matches->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'user_code' => $user->user_code,
                'role' => $user->roleLabel(),
                'is_active' => $user->is_active,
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
