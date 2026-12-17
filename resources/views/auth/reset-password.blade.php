@extends('layouts.auth')

@section('title', 'Choose a new password')

@section('content')
<div class="auth-layout auth-layout--single">
    <section class="ms-card auth-card">
        <p class="eyebrow">Reset your password</p>
        <h2>Choose a new password</h2>
        <p class="auth-lead">Use at least 8 characters.</p>

        @if ($errors->any())
            <div class="auth-error" role="alert">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('password.update') }}" class="auth-form">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="ms-field">
                <label for="email">Email address</label>
                <input class="ms-input" type="email" id="email" name="email" value="{{ old('email', $email) }}" autocomplete="email" required>
            </div>
            <div class="ms-field">
                <label for="password">New password</label>
                <input class="ms-input" type="password" id="password" name="password" autocomplete="new-password" minlength="8" required>
            </div>
            <div class="ms-field">
                <label for="password_confirmation">Type it again</label>
                <input class="ms-input" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" minlength="8" required>
            </div>
            <button class="ms-button" type="submit">Change password</button>
        </form>
    </section>
</div>
@endsection
