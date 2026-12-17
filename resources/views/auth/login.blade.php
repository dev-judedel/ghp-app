<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in — GHP</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <main class="auth-page">
        <div class="auth-card">
            <div class="auth-brand">
                <div class="mark" aria-hidden="true">GHP</div>
                <h1>Group Hospitalization Plan</h1>
                <p>Sign in to continue</p>
            </div>

            @if (session('status'))
                <div class="status-banner" role="status">{{ session('status') }}</div>
            @endif

            @if ($errors->any())
                <div class="status-banner is-error" id="login-error" role="alert">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('login') }}">
                @csrf

                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" @if ($errors->any()) aria-invalid="true" aria-describedby="login-error" @endif>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required autocomplete="current-password">
                </div>

                <button type="submit" class="btn btn-primary btn-block">Log in</button>
            </form>

            <p class="auth-links"><a href="{{ route('password.request') }}">Forgot your password?</a></p>
        </div>
    </main>
</body>
</html>
