@extends('layouts.app')

@section('title', 'Tasks')

@push('styles')
    @vite('resources/css/pages/work.css')
@endpush

@section('page')
<main id="main" class="work-page"><div class="work-container">
    <header class="work-heading"><div><p class="work-eyebrow">Teaching assistant</p><h1>Tasks</h1><p>Open tasks on your assigned teams. Tasks waiting in review come first. With full review you can mark official tasks done and create new ones from a team’s board.</p></div></header>

    @if ($projects->isNotEmpty())
        <nav class="work-tabs" aria-label="Team boards">@foreach ($projects as $project)@foreach ($project->teams as $team)<a href="{{ route('work.board', ['project' => $project->id, 'team' => $team->id]) }}">{{ $project->title }} · {{ $team->name }}</a>@endforeach @endforeach</nav>
    @endif

    @forelse ($tasks as $task)
        <a class="work-row" href="{{ route('work.tasks.show', $task->id) }}">
            <span><strong>{{ $task->title }}</strong><span class="work-meta">{{ $task->team->project->title }} · {{ $task->team->name }} · {{ $task->assignee?->name ?? 'Unassigned' }}</span></span>
            <span class="work-meta">@if($task->due_at)Due {{ $task->due_at->format('D, M j') }}@endif</span>
            <span class="work-flags"><x-badge :tone="['to_do' => 'neutral', 'in_progress' => 'info', 'in_review' => 'review'][$task->status] ?? 'neutral'">{{ $task->statusLabel() }}</x-badge>@if($task->official)<x-badge tone="info">Official</x-badge>@endif @if($task->isOverdue($now))<x-badge tone="danger">Overdue</x-badge>@endif</span>
        </a>
    @empty
        <section class="work-card"><h2>No open tasks</h2><p class="work-note">{{ $projects->isEmpty() ? 'Tasks appear once you’re assigned to a project.' : 'Every task on your teams is done.' }}</p></section>
    @endforelse
</div></main>
@endsection
