<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>New Password · SdachKoFX</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/v2.css') }}">
    <link rel="stylesheet" href="{{ asset('css/theme.css') }}">
    <script src="{{ asset('js/theme.js') }}"></script>
</head>
<body class="auth-body">
    <button class="theme-toggle auth-theme-toggle" type="button" aria-label="Toggle theme"><span class="theme-icon"></span></button>
    <div class="auth-shell" style="position:relative; z-index:10;">
        <div class="auth-brand">
            <span class="brand-mark" style="width:42px;height:42px;min-width:42px;flex-shrink:0;padding:0;overflow:hidden;border-radius:10px;display:inline-flex;align-items:center;justify-content:center;background:#050811;border:1px solid rgba(94,159,232,0.5);"><img src="{{ asset('images/sdachkofx-logo.jpg') }}" alt="SdachKoFX" width="42" height="42" style="width:100%;height:100%;object-fit:cover;display:block;"></span>
            <div><strong>SdachKoFX</strong><div class="muted">Set New Password</div></div>
        </div>
        <div class="card auth-card">
            <h1>Choose a new password</h1>
            <p class="muted">Enter a new password of at least 8 characters.</p>
            @if($errors->any())
                <div class="alert alert-error">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('password.update') }}" class="form-stack">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <label>Email
                    <input class="input" type="email" name="email" value="{{ old('email', $email) }}" required>
                </label>
                <label>New password
                    <input class="input" type="password" name="password" required autofocus>
                </label>
                <label>Confirm new password
                    <input class="input" type="password" name="password_confirmation" required>
                </label>
                <button class="btn btn-primary" type="submit">Update password</button>
            </form>
        </div>
    </div>
    @include('partials.christmas_fx')
</body>
</html>
