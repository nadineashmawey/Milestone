@extends('layouts.app')

@section('title', $project->title)

@push('styles')
    @vite('resources/css/pages/work.css')
@endpush

@php
    $academic = ! $project->isIndependent();
@endphp

@section('page')
<main id="main" class="work-page"><div class="work-container">
    <a class="work-back" href="{{ route('student.projects.index') }}">← My Projects</a>

    <header class="work-heading">
        <div>
            <p class="work-eyebrow">{{ $academic ? $project->course?->label() : 'Independent project · No grading · Up to 10 members' }}</p>
            <h1>{{ $project->title }}</h1>
            <p>{{ $academic ? ($project->professor?->name ?? 'No professor yet') : 'Created '.$project->created_at?->format('M j, Y') }}@if($team) · {{ $team->name }}@endif · {{ $summary['progress'] }}% {{ $academic ? 'of milestone weight approved' : 'of tasks done' }}</p>
            <div class="work-progress" role="img" aria-label="{{ $summary['progress'] }}% complete"><span style="width: {{ $summary['progress'] }}%"></span></div>
        </div>
        @if ($project->status === 'archived')<x-badge>Completed · read only</x-badge>@endif
    </header>

    @if (session('success'))<x-alert tone="success" :title="session('success')" />@endif

    <nav class="work-tabs" aria-label="Project sections">
        @if ($team)<a href="{{ route('work.board', $project->id) }}">Board</a><a href="{{ route('work.board', $project->id) }}#blockers">Blockers</a><a href="{{ route('work.board', $project->id) }}#chat">Chat</a>@endif
        @if ($academic)<a href="{{ route('student.milestones.index', $project->id) }}">Milestones</a>@endif
        <a href="{{ route('student.team.show', $project->id) }}">Team</a>
    </nav>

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
                        <p><strong>{{ $next->title }}</strong></p>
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

    @if ($broadcasts->isNotEmpty())
        <section class="work-card"><h2>From your professor</h2>
            @foreach ($broadcasts as $message)<div class="work-message is-broadcast"><p class="work-meta"><strong>{{ $message->author?->name }}</strong> · {{ $message->created_at?->format('M j, g:i A') }}</p><p>{{ $message->body }}</p></div>@endforeach
        </section>
    @endif
</div></main>
@endsection
