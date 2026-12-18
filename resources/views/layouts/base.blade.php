<!DOCTYPE html>
<html lang="en" @foreach (\App\Support\Accessibility::attributes() as $attribute => $value) {{ $attribute }}="{{ $value }}" @endforeach>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Milestone') · Milestone</title>
    <meta name="color-scheme" content="light dark">
    @include('partials.theme-init')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body>
    <a class="ms-skip-link" href="#main">Skip to content</a>
    @yield('body')
    @stack('scripts')
</body>
</html>
