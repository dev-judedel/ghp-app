<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot password — GHP</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <main class="auth-page">
        <div class="auth-card">
            <div class="auth-brand">
                <div class="mark" aria-hidden="true">GHP</div>
                <h1>Forgot password</h1>
                <p>Enter your account email and we'll send you a reset link.</p>
            </div>

            @if (session('status'))
                <div class="status-banner" role="status">{{ session('status') }}</div>
            @endif

            @if ($errors->any())
                <div class="status-banner is-error" id="forgot-error" role="alert">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('password.email') }}">
                @csrf

                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" @if ($errors->any()) aria-invalid="true" aria-describedby="forgot-error" @endif>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Send reset link</button>
            </form>

            <p class="auth-links"><a href="{{ route('login') }}">&larr; Back to log in</a></p>
        </div>
    </main>
</body>
</html>
