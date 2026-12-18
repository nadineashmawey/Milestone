@extends('layouts.auth')

@section('title', 'Enter your code')

@section('content')
<div class="auth-layout">
    @include('auth.partials.intro', ['pill' => 'Second step', 'headline' => 'One more check.', 'text' => 'Your account asks for a code as well as your password.', 'points' => ['Open your authenticator app', 'Find Milestone', 'Type the six digits it shows']])
    <section class="ms-card auth-card">
        <p class="eyebrow">Two-factor authentication</p>
        <h2>Enter your code</h2>
        <p class="auth-lead">Type the six digits from your authenticator app. Lost your phone? Use one of your recovery codes.</p>
        <form method="POST" action="{{ route('two-factor.answer') }}" class="auth-form">
            @csrf
            <div class="ms-field">
                <label for="code">Code</label>
                <input class="ms-input" id="code" name="code" autocomplete="one-time-code" maxlength="20" required autofocus @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                @error('code')<small class="field-error" id="code-error" role="alert">{{ $message }}</small>@enderror
            </div>
            <button class="ms-button" type="submit">Continue</button>
        </form>
        <p class="auth-switch"><a href="{{ route('login') }}">Back to sign in</a></p>
    </section>
</div>
@endsection
