@extends('layouts.app')

@section('title', 'Course assistant')

@push('styles')
    @vite(['resources/css/pages/work.css', 'resources/css/pages/assistant.css'])
@endpush
@push('scripts')
    @vite('resources/js/pages/assistant.js')
@endpush

@section('page')
<main id="main" class="work-page"><div class="work-container as-ask">
    <header class="work-heading"><div>
        <p class="work-eyebrow">{{ __('assistant.eyebrow') }}</p>
        <h1>{{ __('assistant.title') }}</h1>
        <p>{{ __('assistant.intro') }}</p>
    </div></header>

    <div class="ask-layout">
        <section class="work-card ask-panel" aria-label="{{ __('assistant.title') }}">
            @if ($enabled)
                <div class="ask-log" data-ask-log aria-live="polite" aria-relevant="additions">
                    <p class="work-note" data-ask-empty>{{ __('assistant.empty') }}</p>
                </div>
                <form class="ask-form" data-ask-form action="{{ route('student.assistant.ask') }}" method="POST" data-messages="{{ json_encode(__('assistant.states')) }}" data-help="{{ route('help') }}">
                    @csrf
                    <label class="ms-field__label" for="ask-question">{{ __('assistant.label') }}</label>
                    <div class="ask-row">
                        <textarea id="ask-question" name="question" class="ms-input" rows="2" minlength="3" maxlength="500" required aria-describedby="ask-note"></textarea>
                        <button class="ms-button ms-button--primary" type="submit" data-ask-send>{{ __('assistant.send') }}</button>
                    </div>
                    <p class="work-note" id="ask-note">{{ __('assistant.note') }}</p>
                </form>
                <noscript><p class="work-note">{{ __('assistant.noscript') }}</p></noscript>
            @else
                <h2>{{ __('assistant.off_title') }}</h2>
                <p class="work-note">{{ __('assistant.off') }} <a href="{{ route('help') }}">{{ __('assistant.help') }}</a></p>
            @endif
        </section>

        <aside class="work-card"><h2>{{ __('assistant.sources') }}</h2>
            <ul class="work-list">
                <li><a href="{{ route('student.dashboard') }}">Your enrolled courses</a> <span class="work-meta">Current account records</span></li>
                <li><a href="{{ route('student.projects.index') }}">Your projects</a> <span class="work-meta">Current account records</span></li>
                @forelse ($sources as $source)
                    <li><a href="{{ $source->href() }}">{{ $source->title }}</a> @if ($source->course)<span class="work-meta">{{ $source->course->code }}</span>@endif</li>
                @empty
                    <li class="work-empty">{{ __('assistant.no_sources') }}</li>
                @endforelse
            </ul>
        </aside>
    </div>
</div></main>
@endsection
