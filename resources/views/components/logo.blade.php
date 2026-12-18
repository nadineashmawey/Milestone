{{-- The Milestone logo. The dark version has light lettering, so it needs no plate behind it; base.css shows the right one. --}}
@props(['alt' => 'Milestone'])
<img {{ $attributes->class(['ms-logo-light']) }} src="{{ asset('images/milestone-logo.png') }}" alt="{{ $alt }}" width="640" height="149">
<img {{ $attributes->class(['ms-logo-dark']) }} src="{{ asset('images/milestone-logo-dark.png') }}" alt="{{ $alt }}" width="640" height="149">
