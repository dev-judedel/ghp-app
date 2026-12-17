<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset password — GHP</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <div class="auth-page">
        <div class="auth-card">
            <div class="auth-brand">
                <div class="mark">GHP</div>
                <h1>Reset password</h1>
                <p>Choose a new password for your account.</p>
            </div>

            @if ($errors->any())
                <div class="field">
                    <p class="error">{{ $errors->first() }}</p>
                </div>
            @endif

            <form method="POST" action="{{ route('password.update') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="{{ old('email', $email) }}" required autocomplete="username">
                </div>

                <div class="field">
                    <label for="password">New password</label>
                    <input type="password" id="password" name="password" required minlength="8" autofocus autocomplete="new-password">
                    <p class="hint">Minimum 8 characters.</p>
                </div>

                <div class="field">
                    <label for="password_confirmation">Confirm new password</label>
                    <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" autocomplete="new-password">
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center;">Reset password</button>
            </form>
        </div>
    </div>
</body>
</html>
