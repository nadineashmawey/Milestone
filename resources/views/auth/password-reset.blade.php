@extends('layouts.auth')

@section('title', 'Set a new password')

@section('content')
<div class="auth-layout">
    @include('auth.partials.intro', [
        'pill' => 'Account access',
        'headline' => 'Choose a new password.',
        'text' => 'Set a password you can remember to return to your Milestone workspace.',
        'points' => ['Use at least 8 characters', 'Choose a password you don’t use elsewhere', 'Sign in securely after saving'],
    ])
    <section class="ms-card auth-card">
        <p class="eyebrow">Password help</p>
        <h2>Set a new password</h2>
        <p class="auth-lead">Your password must be at least 8 characters.</p>
        @if ($errors->any())<div class="auth-error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('password.update') }}" class="auth-form">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="ms-field"><label for="email">Email address</label><input class="ms-input" type="email" id="email" name="email" value="{{ old('email', $email) }}" autocomplete="email" required></div>
            <div class="ms-field"><label for="password">New password</label><input class="ms-input" type="password" id="password" name="password" autocomplete="new-password" minlength="8" maxlength="128" required></div>
            <div class="ms-field"><label for="password_confirmation">Confirm new password</label><input class="ms-input" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" minlength="8" maxlength="128" required></div>
            <button class="ms-button" type="submit">Save password</button>
        </form>
    </section>
</div>
@endsection
