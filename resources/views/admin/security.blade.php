@extends('layouts.admin')

@section('title', 'Security')

@push('styles')
    <link rel="stylesheet" href="{{ route('admin.assets.css', ['path' => 'pages/admin-support.css']) }}">
@endpush

@section('content')
<x-admin.page-header eyebrow="Admin · Your account" title="Security" description="Ask for a code from your phone as well as your password when you sign in." />
@if (session('status'))<x-alert tone="success" :title="session('status')" />@endif
@if (session('recovery_codes'))
    <x-alert tone="success" title="Two-factor authentication is on">
        <p>Save these recovery codes somewhere safe. Each one signs you in once if you lose your phone, and they won’t be shown again.</p>
        <ul class="security-codes">@foreach (session('recovery_codes') as $code)<li><code>{{ $code }}</code></li>@endforeach</ul>
    </x-alert>
@endif
<section class="card support-block" aria-labelledby="security-title">
    <h2 id="security-title">Two-factor authentication <x-badge :tone="$user->two_factor_confirmed_at ? 'success' : 'neutral'">{{ $user->two_factor_confirmed_at ? 'On' : 'Off' }}</x-badge></h2>
    @if ($user->two_factor_confirmed_at)
        <p>On since {{ $user->two_factor_confirmed_at->display('F j, Y') }}. You have {{ count($user->two_factor_recovery_codes ?? []) }} recovery {{ \Illuminate\Support\Str::plural('code', count($user->two_factor_recovery_codes ?? [])) }} left.</p>
        <form method="POST" action="{{ route('admin.security.disable') }}" class="security-form">@csrf @method('DELETE')
            <x-input id="security-password" name="password" type="password" label="Your password" autocomplete="current-password" required />
            <x-button type="submit" variant="danger">Turn off two-factor authentication</x-button>
        </form>
    @elseif ($user->two_factor_secret)
        <ol class="security-steps">
            <li>Open an authenticator app on your phone and add an account by typing a key.</li>
            <li>Type this key: <code class="security-key">{{ implode(' ', str_split($user->two_factor_secret, 4)) }}</code> <a href="{{ $link }}">Or open it on this device</a></li>
            <li>Type the six digits the app shows.</li>
        </ol>
        <form method="POST" action="{{ route('admin.security.confirm') }}" class="security-form">@csrf
            <x-input id="security-code" name="code" label="Code from the app" autocomplete="one-time-code" inputmode="numeric" maxlength="7" required />
            <x-button type="submit">Turn on</x-button>
        </form>
    @else
        <p>It’s off. You need an authenticator app on your phone, such as the one built into your password manager.</p>
        <form method="POST" action="{{ route('admin.security.begin') }}" class="security-form">@csrf
            <x-input id="security-password" name="password" type="password" label="Your password" autocomplete="current-password" required />
            <x-button type="submit">Set up two-factor authentication</x-button>
        </form>
    @endif
</section>
@endsection
