@extends('layouts.app')

@section('title', 'Calendar')

@push('styles')
    @vite(['resources/css/pages/work.css', 'resources/css/pages/calendar.css'])
@endpush

@php($kinds = ['milestone' => 'Milestone', 'task' => 'Task', 'reminder' => 'Your reminder'])

@section('page')
<main id="main" class="work-page"><div class="work-container">
    <header class="work-heading">
        <div><p class="work-eyebrow">Calendar</p><h1>{{ $month->format('F Y') }}</h1><p>Milestones and task dates come from your projects. Only you see your reminders.</p></div>
        <nav class="work-actions" aria-label="Month">
            <a class="ms-button" href="{{ route($route, ['month' => $month->subMonth()->format('Y-m')]) }}">← {{ $month->subMonth()->format('M') }}</a>
            <a class="ms-button" href="{{ route($route) }}">Today</a>
            <a class="ms-button" href="{{ route($route, ['month' => $month->addMonth()->format('Y-m')]) }}">{{ $month->addMonth()->format('M') }} →</a>
        </nav>
    </header>

    @if (session('success'))<x-alert tone="success" :title="session('success')" />@endif

    <div class="cal-layout">
        <div>
            {{-- The month grid, from 48rem up. Phones get the list below it. --}}
            <table class="cal-grid">
                <caption class="ms-sr">{{ $month->format('F Y') }}</caption>
                <thead><tr>@foreach ($days->take(7) as $day)<th scope="col"><abbr title="{{ $day->format('l') }}">{{ $day->format('D') }}</abbr></th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($days->chunk(7) as $week)
                        <tr>@foreach ($week as $day)
                            <td @class(['is-other' => ! $day->isSameMonth($month), 'is-today' => $day->isSameDay($today)])>
                                <time datetime="{{ $day->format('Y-m-d') }}" @if($day->isSameDay($today)) aria-label="Today, {{ $day->format('F j') }}" @endif>{{ $day->day }}</time>
                                @foreach ($byDay->get($day->format('Y-m-d'), []) as $event)
                                    <{{ $event['href'] ? 'a' : 'span' }} @if($event['href']) href="{{ $event['href'] }}" @endif class="cal-event cal-event--{{ $event['kind'] }}" title="{{ $kinds[$event['kind']] }}: {{ $event['title'] }}{{ $event['project'] ? ', '.$event['project'] : '' }}">
                                        <span class="ms-sr">{{ $kinds[$event['kind']] }}:</span> {{ $event['title'] }}
                                        @if ($event['badge'])<small>{{ $event['badge'] }}</small>@endif
                                    </{{ $event['href'] ? 'a' : 'span' }}>
                                @endforeach
                            </td>
                        @endforeach</tr>
                    @endforeach
                </tbody>
            </table>

            <div class="cal-list">
                @forelse ($inMonth as $date => $events)
                    <section><h2>{{ $events[0]['at']->format('l, M j') }}</h2>
                        <ul>@foreach ($events as $event)
                            <li class="cal-item cal-item--{{ $event['kind'] }}">
                                <p>@if ($event['href'])<a href="{{ $event['href'] }}">{{ $event['title'] }}</a>@else{{ $event['title'] }}@endif @if ($event['badge'])<x-badge tone="warning">{{ $event['badge'] }}</x-badge>@endif</p>
                                <p class="work-meta">{{ $kinds[$event['kind']] }} · {{ $event['at']->display('g:i A') }}{{ $event['project'] ? ' · '.$event['project'] : '' }}</p>
                            </li>
                        @endforeach</ul>
                    </section>
                @empty
                    <p class="work-card work-empty">Nothing is due in {{ $month->format('F') }}.</p>
                @endforelse
            </div>
            <ul class="cal-key" aria-label="Colours">@foreach ($kinds as $kind => $label)<li><span class="cal-dot cal-dot--{{ $kind }}"></span>{{ $label }}</li>@endforeach</ul>
        </div>

        <aside class="cal-aside">
            <section class="work-card"><h2>Add a reminder</h2>
                <form method="POST" action="{{ route('calendar.reminders.store') }}" class="work-form">@csrf
                    <x-input id="reminder-title" name="title" label="What should we remind you about?" maxlength="120" required />
                    <x-input id="reminder-at" name="remind_at" type="datetime-local" label="When" :value="now()->addDay()->setTime(9, 0)->format('Y-m-d\TH:i')" required />
                    <button class="ms-button ms-button--primary" type="submit">Add reminder</button>
                </form>
            </section>
            <section class="work-card"><h2>Your reminders</h2>
                <ul class="work-list">
                    @forelse ($reminders as $reminder)
                        <li class="cal-reminder"><span>{{ $reminder->title }} <span class="work-meta">{{ $reminder->remind_at->display('M j, Y · g:i A') }}</span></span>
                            <form method="POST" action="{{ route('calendar.reminders.destroy', $reminder) }}">@csrf @method('DELETE')<button class="ms-button ms-button--small" type="submit" aria-label="Delete {{ $reminder->title }}">Delete</button></form></li>
                    @empty
                        <li class="work-empty">None yet. You’ll get a notification at the time you choose.</li>
                    @endforelse
                </ul>
            </section>
        </aside>
    </div>
</div></main>
@endsection
