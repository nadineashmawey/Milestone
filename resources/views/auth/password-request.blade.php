@extends('layouts.auth')

@section('title', 'Reset password')

@section('content')
<div class="auth-layout">
    @include('auth.partials.intro', [
        'pill' => 'Account access',
        'headline' => 'Get back to your workspace.',
        'text' => 'We’ll email a secure link to set a new password for your account.',
        'points' => ['The link expires after one hour', 'Your account stays protected', 'You can request another link if needed'],
    ])
    <section class="ms-card auth-card">
        <p class="eyebrow">Password help</p>
        <h2>Reset your password</h2>
        <p class="auth-lead">Enter the email address used for your account.</p>
        @if (session('status'))<p class="auth-success" role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="auth-error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('password.email') }}" class="auth-form">
            @csrf
            <div class="ms-field"><label for="email">Email address</label><input class="ms-input" type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus></div>
            <button class="ms-button" type="submit">Send reset link</button>
        </form>
        <p class="auth-switch"><a href="{{ route('login') }}">Back to sign in</a></p>
    </section>
</div>
@endsection
