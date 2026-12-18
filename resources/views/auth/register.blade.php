@extends('layouts.auth')

@section('title', 'Create account')

@section('content')
<div class="auth-layout">

    @include('auth.partials.intro', [
        'pill'     => 'Your project workspace',
        'headline' => 'Build something great together.',
        'text'     => 'Organize your capstone projects, collaborate with your team, and keep every milestone on track.',
        'points'   => [
            'Keep tasks, files, and deadlines organized',
            'Track project progress in one workspace',
            'Choose academic or independent project management',
        ],
    ])

    <section class="ms-card auth-card">
        <p class="eyebrow">Get started</p>
        <h2>Create your account</h2>
        <p class="auth-lead">Join Milestone and set up your project workspace.</p>

        @if ($errors->any())
            <div class="auth-error" role="alert" tabindex="-1" data-error-summary>
                <strong>We couldn’t create your account yet.</strong>
                <p>Review the fields below and try again.</p>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('register.submit') }}" class="auth-form">
            @csrf

            <fieldset class="auth-account-types">
                <legend>How will you use Milestone?</legend>

                <div class="account-type-options">
                    <label class="account-type-option">
                        <input type="radio" name="account_type" value="miu"
                               {{ old('account_type') === 'miu' ? 'checked' : '' }} required @if ($errors->has('account_type')) aria-invalid="true" aria-describedby="account-type-error" @endif>
                        <span class="account-type-title">University projects</span>
                        <span class="account-type-description">
                            Join a course project with your university, professor, or TA.
                        </span>
                        <span class="account-type-tag">Requires MIU email</span>
                    </label>

                    <label class="account-type-option is-green">
                        <input type="radio" name="account_type" value="independent"
                               {{ old('account_type') === 'independent' ? 'checked' : '' }} required @if ($errors->has('account_type')) aria-invalid="true" aria-describedby="account-type-error" @endif>
                        <span class="account-type-title">Independent projects</span>
                        <span class="account-type-description">
                            Create your own project and invite teammates.
                        </span>
                        <span class="account-type-tag">Requires approved university email</span>
                    </label>
                </div>
                @error('account_type')<small class="field-error" id="account-type-error">{{ $message }}</small>@enderror
            </fieldset>

            <div class="ms-field">
                <label for="name">Full name</label>
                <input class="ms-input" type="text" id="name" name="name"
                       value="{{ old('name') }}" autocomplete="name"
                       placeholder="Enter your full name" maxlength="161" aria-describedby="name-hint" required @if ($errors->has('name')) aria-invalid="true" @endif>
                <small id="name-hint" class="field-hint">Use the name you want teammates to recognize.</small>
                @error('name')<small class="field-error" id="name-error">{{ $message }}</small>@enderror
            </div>

            <div class="ms-field">
                <label for="email">Email address</label>
                <input class="ms-input" type="email" id="email" name="email"
                       value="{{ old('email') }}" autocomplete="email"
                       placeholder="you@example.com" maxlength="255" aria-describedby="email-hint" required @if ($errors->has('email')) aria-invalid="true" @endif>
                <small id="email-hint" class="field-hint" aria-live="polite"></small>
                @error('email')<small class="field-error" id="email-error">{{ $message }}</small>@enderror
            </div>

            <div class="auth-grid-2">
                <div class="ms-field">
                    <label for="password">Password</label>
                    <div class="password-wrap">
                        <input class="ms-input" type="password" id="password" name="password"
                               autocomplete="new-password" placeholder="At least 8 characters" maxlength="128" aria-describedby="password-hint password-live-feedback" required @if ($errors->has('password')) aria-invalid="true" @endif>
                        <button type="button" class="password-toggle"
                                data-toggle-password="password" aria-pressed="false">Show</button>
                    </div>
                    <small id="password-hint" class="field-hint">Use at least 8 characters. A longer passphrase is easier to remember.</small>
                    <small id="password-live-feedback" class="field-hint" aria-live="polite"></small>
                    @error('password')<small class="field-error" id="password-error">{{ $message }}</small>@enderror
                </div>

                <div class="ms-field">
                    <label for="password_confirmation">Confirm password</label>
                    <div class="password-wrap">
                        <input class="ms-input" type="password" id="password_confirmation"
                               name="password_confirmation" autocomplete="new-password"
                               placeholder="Enter it again" maxlength="128" required @if ($errors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif>
                        <button type="button" class="password-toggle"
                                data-toggle-password="password_confirmation" aria-pressed="false">Show</button>
                    </div>
                </div>
            </div>

            <button class="ms-button" type="submit">Create account</button>
        </form>

        <p class="auth-switch">
            Already have an account?
            <a href="{{ route('login') }}">Sign in</a>
        </p>
    </section>
</div>

<script>
document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var input = document.getElementById(btn.dataset.togglePassword);
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.textContent = show ? 'Hide' : 'Show';
        btn.setAttribute('aria-pressed', show);
    });
});
var errorSummary = document.querySelector('[data-error-summary]');
if (errorSummary) errorSummary.focus();

// Give immediate, non-blocking feedback as users complete each field.
(function () {
    var form = document.querySelector('.auth-form');
    if (!form) return;
    var password = document.getElementById('password');
    var confirmation = document.getElementById('password_confirmation');
    var passwordFeedback = document.getElementById('password-live-feedback');
    var confirmError = document.createElement('small');
    confirmError.className = 'field-error';
    confirmError.id = 'confirmation-error';
    confirmError.hidden = true;
    confirmation.closest('.ms-field').appendChild(confirmError);

    function checkConfirmation() {
        var mismatch = confirmation.value.length > 0 && password.value !== confirmation.value;
        confirmError.textContent = mismatch ? 'These passwords don’t match yet.' : '';
        confirmError.hidden = !mismatch;
        if (mismatch) {
            confirmation.setAttribute('aria-invalid', 'true');
            confirmation.setAttribute('aria-describedby', 'confirmation-error');
        } else {
            confirmation.removeAttribute('aria-invalid');
            if (confirmation.getAttribute('aria-describedby') === 'confirmation-error') confirmation.removeAttribute('aria-describedby');
        }
    }
    function checkPasswordLength() {
        var tooShort = password.value.length > 0 && password.value.length < 8;
        passwordFeedback.textContent = tooShort ? (8 - password.value.length) + ' more character' + (8 - password.value.length === 1 ? '' : 's') + ' needed.' : '';
        if (tooShort) {
            password.setAttribute('aria-invalid', 'true');
        } else if (!document.querySelector('[id="password-error"]')) {
            password.removeAttribute('aria-invalid');
        }
        return tooShort;
    }
    password.addEventListener('input', function () {
        checkPasswordLength();
        checkConfirmation();
    });
    confirmation.addEventListener('input', checkConfirmation);
    form.addEventListener('submit', function (event) {
        var tooShort = checkPasswordLength();
        checkConfirmation();
        if (tooShort || !form.checkValidity()) {
            event.preventDefault();
            if (tooShort) password.focus();
            else form.reportValidity();
        }
    });
})();

// Email hint follows the chosen account type
(function () {
    var hint = document.getElementById('email-hint');
    var text = {
        miu: 'Use your MIU email address.',
        independent: 'Use your approved university email address.',
        none: 'All Milestone accounts require an approved university email address.'
    };
    function update() {
        var picked = document.querySelector('input[name="account_type"]:checked');
        hint.textContent = text[picked ? picked.value : 'none'];
    }
    document.querySelectorAll('input[name="account_type"]').forEach(function (r) {
        r.addEventListener('change', update);
    });
    update();
})();
</script>
@endsection
