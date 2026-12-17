@extends('layouts.app')

@section('title', 'My tasks')

@push('styles')
    @vite('resources/css/pages/work.css')
@endpush

@section('page')
<main id="main" class="work-page"><div class="work-container">
    <a class="work-back" href="{{ route('student.projects.index') }}">← My Projects</a>
    <header class="work-heading"><div><p class="work-eyebrow">Student · Work queue</p><h1>My tasks</h1><p>Tasks assigned to you across your projects. Overdue tasks are flagged with no penalty.</p></div></header>

    <nav class="work-tabs" aria-label="Filter tasks">
        @foreach (['open' => 'Open', 'week' => 'Due this week', 'overdue' => 'Overdue', 'review' => 'In review', 'done' => 'Done', 'all' => 'All'] as $key => $label)
            <a href="{{ route('student.tasks.index', ['show' => $key]) }}" @if($filter === $key) aria-current="page" style="color: var(--color-link); font-weight: var(--weight-strong)" @endif>{{ $label }} <span class="work-meta">{{ $counts[$key] }}</span></a>
        @endforeach
    </nav>

    @if ($counts['all'] === 0)
        <section class="work-card"><h2>No tasks yet</h2><p class="work-note">Tasks from your projects will appear here once someone assigns one to you.</p></section>
    @elseif ($tasks->isEmpty())
        <p class="work-empty">Nothing in this list.</p>
    @else
        <div class="work-mytasks" role="list">
            @foreach ($tasks as $task)
                <a class="work-row" role="listitem" href="{{ route('work.tasks.show', $task->id) }}">
                    <span><strong>{{ $task->title }}</strong><span class="work-meta">{{ $task->team->project->title }} · {{ $task->team->name }}@if($task->parent) · under “{{ $task->parent->title }}”@endif</span></span>
                    <span class="work-meta">@if($task->due_at)Due {{ $task->due_at->format('D, M j · g:i A') }}@else No due date @endif</span>
                    <span class="work-flags">
                        <x-badge :tone="['to_do' => 'neutral', 'in_progress' => 'info', 'in_review' => 'review', 'done' => 'success'][$task->status]">{{ $task->statusLabel() }}</x-badge>
                        @if ($task->changes_requested)<x-badge tone="warning">Changes requested</x-badge>@endif
                        @if ($task->blocked && $task->status !== 'done')<x-badge tone="danger">Blocked</x-badge>@endif
                        @if ($task->isOverdue($now))<x-badge tone="danger">Overdue</x-badge>@endif
                    </span>
                </a>
            @endforeach
        </div>
    @endif
</div></main>
@endsection
