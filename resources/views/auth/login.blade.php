@extends('layouts.auth')

@section('title', 'Sign in')

@section('content')
<div class="auth-layout">
    @include('auth.partials.intro', [
        'pill' => 'University project management',
        'headline' => 'Group projects that don’t fall apart.',
        'text' => 'One focused workspace for academic supervision and student-led independent projects.',
        'points' => [
            'One clear source for tasks, files, and deadlines',
            'Review workflows with transparent permissions',
            'Academic and independent projects together',
        ],
    ])

    <section class="ms-card auth-card">
        <p class="eyebrow">Welcome back</p>
        <h2>Sign in to Milestone</h2>
        <p class="auth-lead">Use your MIU or independent-project account to continue.</p>

        @if (session('status'))
            <div class="auth-notice" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="auth-error" role="alert" tabindex="-1" data-error-summary>
                <strong>We couldn’t sign you in.</strong>
                <p>Check the highlighted fields and try again.</p>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('login.submit') }}" class="auth-form">
            @csrf
            <div class="ms-field">
                <label for="email">Email address</label>
                <input class="ms-input" type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="email" placeholder="you@example.com" maxlength="255" required autofocus @if ($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif>
                @error('email')<small class="field-error" id="email-error">{{ $message }}</small>@enderror
            </div>
            <div class="ms-field">
                <label for="password">Password</label>
                <div class="password-wrap">
                    <input class="ms-input" type="password" id="password" name="password" autocomplete="current-password" placeholder="Enter your password" maxlength="4096" required @if ($errors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif>
                    <button type="button" class="password-toggle" data-toggle-password="password" aria-pressed="false">Show</button>
                </div>
                @error('password')<small class="field-error" id="password-error">{{ $message }}</small>@enderror
            </div>
            <div class="auth-row">
                <label class="check-inline"><input type="checkbox" name="remember" value="1"> Remember me</label>
                <a class="auth-link" href="{{ route('password.request') }}">Forgot password?</a>
            </div>
            <button class="ms-button" type="submit">Sign in</button>
        </form>
        <p class="auth-switch">Don’t have an account? <a href="{{ route('register') }}">Create account</a></p>

        @if (config('demo.enabled') && ! app()->environment('production'))
            {{-- Demo accounts for testing (config/demo.php). Each button signs in through the normal login route. --}}
            <section class="auth-demo" aria-labelledby="auth-demo-title">
                <h3 id="auth-demo-title">Demo accounts for testing</h3>
                <p>One click signs you in. Or type an email below with the password <code>{{ config('demo.password') }}</code>. Run <code>php artisan migrate:fresh --seed</code> if they don’t work.</p>
                <ul>
                    @foreach (config('demo.accounts') as $account)
                        <li>
                            <form method="POST" action="{{ route('login.submit') }}">
                                @csrf
                                <input type="hidden" name="email" value="{{ $account['email'] }}">
                                <input type="hidden" name="password" value="{{ config('demo.password') }}">
                                <button type="submit">
                                    <strong>{{ $account['name'] }}</strong>
                                    <span>{{ $account['label'] }} · {{ $account['email'] }}</span>
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </section>
</div>

<script>
document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
    button.addEventListener('click', function () {
        var input = document.getElementById(button.dataset.togglePassword);
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.textContent = show ? 'Hide' : 'Show';
        button.setAttribute('aria-pressed', show);
    });
});
var errorSummary = document.querySelector('[data-error-summary]');
if (errorSummary) errorSummary.focus();
</script>
@endsection
