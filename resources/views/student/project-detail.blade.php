@extends('layouts.app')

@section('title', $project->title)

@push('styles')
    @vite(['resources/css/pages/work.css', 'resources/css/student-projects.css'])
@endpush

@push('scripts')
    @vite(['resources/js/pages/board.js', 'resources/js/pages/project-tabs.js'])
@endpush

@php
    $academic = ! $project->isIndependent();
@endphp

@section('page')
<main id="main" class="detail-page"><div class="detail-container" data-project-tabs>
    <a class="back-link" href="{{ route('student.projects.index') }}">← My Projects</a>

    <header class="detail-heading">
        <div>
            <p class="projects-eyebrow">{{ $academic ? $project->course?->label() : 'Independent project · No grading · Up to 10 members' }}</p>
            <h1>{{ $project->title }}</h1>
            <p>{{ $academic ? ($project->professor?->name ?? 'No professor yet') : 'Created '.$project->created_at?->format('M j, Y') }}@if($team) · {{ $team->name }}@endif · {{ $summary['progress'] }}% {{ $academic ? 'of milestone weight approved' : 'of tasks done' }}</p>
            <div class="work-progress" role="img" aria-label="{{ $summary['progress'] }}% complete"><span style="width: {{ $summary['progress'] }}%"></span></div>
        </div>
        @if ($project->isFinished())<x-badge>Completed · read only</x-badge>@endif
    </header>

    @if (session('success'))<x-alert tone="success" :title="session('success')" />@endif

    <nav class="project-tabs" aria-label="Project sections">
        @if ($team)<a class="project-tab is-active" href="#board" data-project-tab="board">Board</a>@endif
        <a class="project-tab" href="#project-overview" data-project-tab="project-overview">Overview</a>
        <a class="project-tab" href="{{ route('student.team.show', $project->id) }}">Formation</a>
        @if ($academic)<a class="project-tab" href="{{ route('student.milestones.index', $project->id) }}#submit">Submit</a><a class="project-tab" href="{{ route('student.milestones.index', $project->id) }}">Grades</a>@endif
        @if ($team)<a class="project-tab" href="#chat" data-project-tab="chat">Chat</a><a class="project-tab" href="#blockers" data-project-tab="blockers">Blockers</a><a class="project-tab" href="{{ route('student.projects.records', $project->id) }}">Your files &amp; contribution</a>@endif
        <a class="project-tab" href="{{ route('student.calendar.index') }}">Calendar</a>
    </nav>

    @if ($boardData)
        <div class="detail-panel" data-board>
            @include('work.partials.board-content', $boardData)
        </div>
    @endif

    <section id="project-overview" data-project-panel="project-overview" class="detail-panel portal-panel" aria-label="Project overview">

    @if ($project->description)<section class="work-card"><h2>About</h2><p class="work-text">{{ $project->description }}</p></section>@endif

    @unless ($team)
        <section class="work-card"><h2>You don’t have a team yet</h2><p class="work-note">The board, blockers and chat open once you’re on a team.</p><p><a class="ms-button ms-button--primary" href="{{ route('student.team.show', $project->id) }}">Find a team</a></p></section>
    @else
        <div class="work-form-row" style="align-items: stretch">
            <section class="work-card"><h2>Board</h2>
                <dl class="work-dl">@foreach (\App\Models\Task::STATUSES as $status => $label)<div><dt>{{ $label }}</dt><dd>{{ $counts[$status] }}</dd></div>@endforeach</dl>
                <p class="work-meta" style="margin-top:.6rem">{{ $overdue }} overdue · {{ $openBlockers }} open {{ str('blocker')->plural($openBlockers) }}</p>
                <p><a class="ms-button" href="{{ route('work.board', $project->id) }}">Open the board</a></p>
            </section>
            @if ($academic)
                <section class="work-card"><h2>Next milestone</h2>
                    @if ($next)
                        <p><strong>{{ $next->name }}</strong></p>
                        <p class="work-meta">Due {{ $due($next)?->format('D, M j · g:i A') }} · {{ $next->weight }}% of the grade</p>
                        <p><a class="ms-button" href="{{ route('student.milestones.index', $project->id) }}">Go to milestones</a></p>
                    @else
                        <p class="work-note">No upcoming milestones.</p>
                    @endif
                </section>
            @endif
            <section class="work-card"><h2>Team</h2>
                <ul class="work-list">@foreach ($team->members as $member)<li>{{ $member->name }}@if($member->id === $team->leader_id) <x-badge tone="info">Leader</x-badge>@endif</li>@endforeach</ul>
            </section>
        </div>

        <section class="work-card"><h2>Your open tasks</h2>
            @forelse ($mine as $task)
                <p><a href="{{ route('work.tasks.show', $task->id) }}">{{ $task->title }}</a> <span class="work-meta">{{ $task->statusLabel() }}@if($task->due_at) · Due {{ $task->due_at->format('M j') }}@endif @if($task->isOverdue($now)) · Overdue @endif</span></p>
            @empty
                <p class="work-empty">No open tasks for you.</p>
            @endforelse
        </section>
    @endunless

    @if ($team) @include('student.partials.github') @endif

    @if ($broadcasts->isNotEmpty())
        <section class="work-card"><h2>From your professor</h2>
            @foreach ($broadcasts as $message)<div class="work-message is-broadcast"><p class="work-meta"><strong>{{ $message->author?->name }}</strong> · {{ $message->created_at?->format('M j, g:i A') }}</p><p>{{ $message->body }}</p></div>@endforeach
        </section>
    @endif

    @if (! $academic && $team?->leader_id === auth()->id())
        <section class="work-card"><h2>{{ $project->status === 'archived' ? 'Restore this project' : 'Archive this project' }}</h2>
            <p class="work-note">{{ $project->status === 'archived' ? 'Your team can work on it again.' : 'Use this when the work is finished. Everyone on the team can still read it, and you can restore it later.' }}</p>
            <form method="POST" action="{{ route($project->status === 'archived' ? 'student.projects.restore' : 'student.projects.archive', $project->id) }}" class="work-form">@csrf
                @if ($project->status !== 'archived')<label class="work-check"><input type="checkbox" name="confirmed" value="1" required> I want to archive {{ $project->title }}</label>@endif
                <button class="ms-button" type="submit">{{ $project->status === 'archived' ? 'Restore project' : 'Archive project' }}</button>
            </form>
        </section>
    @endif
    </section>
</div></main>
@endsection
