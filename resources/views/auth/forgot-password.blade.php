<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Forgot Password · SdachKoFX</title>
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
            <div><strong>SdachKoFX</strong><div class="muted">Account Recovery</div></div>
        </div>
        <div class="card auth-card">
            <h1>Reset your password</h1>
            <p class="muted">Enter your email address and we will send you a password reset link.</p>
            @if(session('status'))
                <div class="alert alert-success" style="background:var(--green-soft); color:var(--green); padding:12px; border-radius:8px; margin-bottom:14px;">{{ session('status') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-error">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('password.email') }}" class="form-stack">
                @csrf
                <label>Email
                    <input class="input" type="email" name="email" value="{{ old('email') }}" required autofocus>
                </label>
                <button class="btn btn-primary" type="submit">Send reset link</button>
            </form>
            <p class="auth-switch">Remembered your password? <a href="{{ route('login') }}">Back to sign in</a></p>
        </div>
    </div>
    @include('partials.christmas_fx')
</body>
</html>
