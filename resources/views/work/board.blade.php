@extends('layouts.app')

@section('title', $team->name.' board · '.$project->title)

@push('styles')
    @vite(['resources/css/pages/work.css', 'resources/css/student-projects.css', 'resources/js/pages/board.js'])
@endpush

@php
    $staff = $board->isStaff($role);
    $academic = ! $project->isIndependent();
    $roleLabel = ['professor' => 'Professor', 'reviewer' => 'TA · Full review', 'ta' => 'TA · Comment only', 'leader' => 'Team leader', 'member' => 'Team member'][$role];
    $tones = ['to_do' => 'neutral', 'in_progress' => 'info', 'in_review' => 'review', 'done' => 'success'];
@endphp

@section('page')
<main id="main" class="work-page"><div class="work-container" data-board>
    <a class="work-back" href="{{ $staff ? ($role === 'professor' ? route('professor.projects.show', $project->id) : route('ta.dashboard')) : route('student.projects.show', $project->id) }}">← {{ $project->title }}</a>

    <header class="work-heading">
        <div>
            <p class="work-eyebrow">{{ $academic ? ($project->course?->code.' · ') : 'Independent project · ' }}{{ $team->name }} · {{ $roleLabel }}</p>
            <h1>Team board</h1>
        </div>
        @if ($teams->count() > 1)
            <form method="get" action="{{ route('work.board', $project->id) }}" class="work-team-pick">
                <label for="team-pick">Team</label>
                <select id="team-pick" name="team" class="ms-input" onchange="this.form.submit()">
                    @foreach ($teams as $option)<option value="{{ $option->id }}" @selected($option->id === $team->id)>{{ $option->name }}</option>@endforeach
                </select>
                <noscript><button class="ms-button">Open</button></noscript>
            </form>
        @endif
    </header>

    <nav class="work-tabs" aria-label="Board sections">
        <a href="#board">Board</a><a href="#blockers">Blockers @if($blockers->where('status', '!=', 'resolved')->count())<b>{{ $blockers->where('status', '!=', 'resolved')->count() }}</b>@endif</a><a href="#chat">Chat</a>
        @if (! $staff && $academic)<a href="{{ route('student.milestones.index', $project->id) }}">Milestones</a>@endif
        @if (! $staff)<a href="{{ route('student.team.show', $project->id) }}">Team</a>@endif
        @if (! $staff)<a href="{{ route('student.tasks.index') }}">My tasks</a>@endif
    </nav>

    @include('work.partials.board-content')
</div></main>
@endsection
