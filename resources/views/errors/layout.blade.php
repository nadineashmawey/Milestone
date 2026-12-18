<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
{{-- Error pages stand alone: they must show even when the database or the session is what failed. --}}
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('errors.'.$code.'.title') }} · Milestone</title>
    <meta name="color-scheme" content="light dark">
    @include('partials.theme-init')
    @vite(['resources/css/app.css'])
</head>
<body>
    <main id="main" class="ms-error">
        <a href="{{ url('/') }}"><x-logo alt="Milestone home" /></a>
        <h1>{{ __('errors.'.$code.'.title') }}</h1>
        <p>{{ __('errors.'.$code.'.text') }}</p>
        <div class="ms-error__actions">
            <a class="ms-button ms-button--primary" href="{{ url('/') }}">{{ __('errors.home') }}</a>
            <a class="ms-button" href="{{ url('/help') }}#report">{{ __('errors.report') }}</a>
        </div>
        @yield('more')
    </main>
</body>
</html>
