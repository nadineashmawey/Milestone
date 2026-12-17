@extends('layouts.auth')

@section('title', 'Reset your password')

@section('content')
<div class="auth-layout auth-layout--single">
    <section class="ms-card auth-card">
        <p class="eyebrow">Forgot your password?</p>
        <h2>Reset your password</h2>
        <p class="auth-lead">Enter the email you sign in with. We’ll send you a link to choose a new password. If the Admin created your account, use this to set your first password.</p>

        @if (session('status'))
            <div class="auth-notice" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="auth-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="auth-form">
            @csrf
            <div class="ms-field">
                <label for="email">Email address</label>
                <input class="ms-input" type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
            </div>
            <button class="ms-button" type="submit">Send reset link</button>
        </form>
        <p class="auth-switch"><a href="{{ route('login') }}">Back to sign in</a></p>
    </section>
</div>
@endsection
