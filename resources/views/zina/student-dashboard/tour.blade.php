{{-- The first-visit tour. app-shell.js opens it and moves the spotlight; without JavaScript it never shows. --}}
@php
    $steps = [
        ['target' => null, 'title' => 'Welcome to Milestone, '.$d['viewer']['first'], 'text' => 'A quick look at where everything is. You can skip it and come back to it from your profile.'],
        ['target' => '.ms-navbar__nav, [data-navbar-menu-toggle]', 'title' => 'Everything in one place', 'text' => 'Your projects, tasks, milestones and team are one click away, on every page.'],
        ['target' => '.as-next, .as-empty', 'title' => 'Start here', 'text' => 'The top of your dashboard always shows the first thing to do.'],
        ['target' => '.ms-navbar__actions', 'title' => 'Make it yours', 'text' => 'Choose your notifications, date format and text size in your profile. Help and dark mode are here too.'],
    ];
@endphp
<dialog class="as-tour" data-as-tour aria-labelledby="as-tour-title-0">
    <span class="as-tour-spot" data-as-tour-spot aria-hidden="true"></span>
    <form class="as-tour-card" method="POST" action="{{ route('student.tour.seen') }}" data-as-tour-card>
        @csrf
        @foreach ($steps as $index => $step)
            <section data-as-tour-step data-target="{{ $step['target'] }}" @if ($index) hidden @endif>
                <p class="as-tour-count">Step {{ $index + 1 }} of {{ count($steps) }}</p>
                <h2 id="as-tour-title-{{ $index }}" tabindex="-1">{{ $step['title'] }}</h2>
                <p>{{ $step['text'] }}</p>
            </section>
        @endforeach
        <div class="as-tour-buttons">
            <button type="submit" class="ms-button ms-button--small">Skip tour</button>
            <button type="button" class="ms-button ms-button--primary ms-button--small" data-as-tour-next>Next</button>
        </div>
    </form>
</dialog>
