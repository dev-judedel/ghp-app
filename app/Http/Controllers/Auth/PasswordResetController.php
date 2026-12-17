<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Self-service password recovery built on Laravel's password broker
 * (config/auth.php 'passwords.users': 60-minute token, 60-second throttle,
 * tokens stored hashed in password_reset_tokens).
 *
 * Deliberate choices:
 *  - The "request link" response is identical whether or not the email
 *    belongs to an account, so the form can't be used to discover accounts.
 *  - Only ACTIVE accounts can receive/use a link (inactive users can't log
 *    in anyway; see EnsureUserIsActive / AuthenticatedSessionController).
 *  - Routes are throttled on top of the broker's own per-user throttle.
 */
class PasswordResetController extends Controller
{
    private const GENERIC_SENT_MESSAGE = 'If that email belongs to an active account, a password reset link has been sent.';

    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        // The broker's return status is intentionally ignored (unknown
        // email, inactive account, and throttled all look the same).
        Password::sendResetLink([
            'email' => $validated['email'],
            'is_active' => true,
        ]);

        return back()->with('status', self::GENERIC_SENT_MESSAGE);
    }

    public function reset(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset(
            $validated + ['password_confirmation' => $request->input('password_confirmation'), 'is_active' => true],
            function (User $user, string $password) use ($request): void {
                $user->forceFill([
                    'password' => $password, // hashed by the model cast
                    'remember_token' => Str::random(60),
                ])->save();

                activity('auth')
                    ->causedBy($user)
                    ->withProperties(['ip' => $request->ip()])
                    ->log('Reset password via email link');
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'This password reset link is invalid or has expired. Please request a new one.']);
        }

        return redirect()->route('login')->with('status', 'Your password has been reset. You can now log in.');
    }
}
