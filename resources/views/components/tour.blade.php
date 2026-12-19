{{-- The first-visit tour on each role's dashboard (FR-09). components/tour.js opens it and moves the spotlight; without
     JavaScript it never shows. It opens once, and again with ?tour=1 (the link on Profile). --}}
@props(['show' => null])
@php
    $person = \App\Support\CurrentUser::get();
    $role = \App\Support\Navigation::normalise((string) $person?->role);
    $show ??= $person && (request()->boolean('tour') || ! ($person->preferences['tour_seen'] ?? false));
    $steps = [
        ['target' => null, 'title' => __('tour.welcome', ['name' => $role === 'student' ? \Illuminate\Support\Str::before((string) $person?->name, ' ') : $person?->name]), 'text' => __('tour.intro')],
        ['target' => '.ms-navbar__nav, [data-navbar-menu-toggle]', 'title' => __('tour.menu'), 'text' => __('tour.'.$role.'.menu'.($role === 'student' && $person && ! $person->hasMilestones() ? '_independent' : ''))],
        ['target' => '.as-next, .as-empty, [data-tour-start]', 'title' => __('tour.start'), 'text' => __('tour.'.$role.'.start')],
        ['target' => '.ms-navbar__actions', 'title' => __('tour.settings'), 'text' => __('tour.settings_text')],
    ];
@endphp
@if ($show)
<dialog class="as-tour" data-as-tour aria-labelledby="as-tour-title-0">
    <span class="as-tour-spot" data-as-tour-spot aria-hidden="true"></span>
    <form class="as-tour-card" method="POST" action="{{ route('tour.seen') }}" data-as-tour-card>
        @csrf
        @foreach ($steps as $index => $step)
            <section data-as-tour-step data-target="{{ $step['target'] }}" @if ($index) hidden @endif>
                <p class="as-tour-count">{{ __('tour.count', ['step' => $index + 1, 'total' => count($steps)]) }}</p>
                <h2 id="as-tour-title-{{ $index }}" tabindex="-1">{{ $step['title'] }}</h2>
                <p>{{ $step['text'] }}</p>
            </section>
        @endforeach
        <div class="as-tour-buttons">
            <button type="submit" class="ms-button ms-button--small">{{ __('tour.skip') }}</button>
            <button type="button" class="ms-button ms-button--primary ms-button--small" data-as-tour-next data-last="{{ __('tour.finish') }}" data-next="{{ __('tour.next') }}">{{ __('tour.next') }}</button>
        </div>
    </form>
</dialog>
@endif
