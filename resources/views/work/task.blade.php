@extends('layouts.app')

@section('title', $task->title)

@push('styles')
    @vite('resources/css/pages/work.css')
@endpush

@php
    $academic = ! $project->isIndependent();
    $staff = in_array($role, ['professor', 'reviewer', 'ta'], true);
    $steps = array_keys(\App\Models\Task::STATUSES);
    $at = array_search($task->status, $steps, true);
    $reviewer = $academic ? ($task->official ? 'the professor or a full-review TA' : 'the team leader') : 'the team leader';
    $yours = $task->assignee_id !== null && $task->assignee_id === auth()->id();
    $who = $task->assignee?->name ?? 'The assignee';
    $nextStep = match (true) {
        $task->status === 'done' => 'Nothing. This task is done.',
        $task->status === 'in_review' => in_array('done', $moves, true) ? 'Review it, then mark it done or request changes.' : 'Wait for '.$reviewer.' to review it.',
        $task->assignee_id === null => 'Someone needs to be assigned before work starts.',
        (bool) $task->blocked => 'Solve the blocker, then carry on.',
        (bool) $task->changes_requested => ($yours ? 'Make the requested changes' : $who.' makes the requested changes').', then '.($yours ? 'send' : 'sends').' it for review again.',
        $task->status === 'to_do' => $yours ? 'Start work when you’re ready.' : $who.' starts work.',
        default => $yours ? 'Finish the work, add your files, then send it for review.' : $who.' finishes the work and sends it for review.',
    };
    $example = strtok((string) $team->members->first()?->name, ' ') ?: 'Aya';
@endphp

@section('page')
<main id="main" class="work-page"><div class="work-container work-task-page">
    <a class="work-back" href="{{ route('work.board', ['project' => $project->id, 'team' => $team->id]) }}">← {{ $team->name }} board</a>

    @if (session('status'))<x-alert tone="success" :title="session('status')" />@endif
    @if ($errors->any())<x-alert tone="error" :title="$errors->first()" />@endif

    <div data-task class="work-task-body">
    <header class="work-heading">
        <div>
            <div class="work-flags">
                @if ($task->official)<x-badge tone="info">Official task</x-badge>@endif
                @if ($task->changes_requested)<x-badge tone="warning">Changes requested</x-badge>@endif
                @if ($task->blocked && $task->status !== 'done')<x-badge tone="danger">Blocked</x-badge>@endif
                @if ($task->isOverdue($now))<x-badge tone="danger">Overdue · no penalty</x-badge>@endif
            </div>
            <h1>{{ $task->title }}</h1>
            <p>{{ $project->title }} · {{ $team->name }}@if($task->due_at) · Due {{ $task->due_at->format('D, M j · g:i A') }}@endif</p>
        </div>
    </header>

    <div class="work-task-grid">
        <div class="work-task-main">
            <section class="work-card work-status">
                <h2>Status</h2>
                <ol class="work-road" aria-label="Progress">
                    @foreach (\App\Models\Task::STATUSES as $key => $label)
                        <li class="{{ $loop->index < $at ? 'is-done' : ($loop->index === $at ? 'is-current' : '') }}" @if($loop->index === $at) aria-current="step" @endif>{{ $label }}</li>
                    @endforeach
                </ol>
                <p class="work-next"><strong>Next step:</strong> {{ $nextStep }}</p>
                @if ($moves)
                    <div class="work-moves">
                        @foreach (array_diff($moves, ['changes']) as $to)
                            <form method="post" action="{{ route('work.tasks.status', $task->id) }}">@csrf<input type="hidden" name="status" value="{{ $to }}"><button class="ms-button {{ in_array($to, ['done', 'in_review'], true) ? 'ms-button--primary' : '' }}" type="submit">{{ ['to_do' => 'Back to To do', 'in_progress' => $task->status === 'to_do' ? 'Start work' : ($task->status === 'done' ? 'Reopen' : 'Back to In progress'), 'in_review' => 'Send for review', 'done' => 'Mark done'][$to] }}</button></form>
                        @endforeach
                    </div>
                @endif
                @if (in_array('changes', $moves, true))
                    <form id="review" method="post" action="{{ route('work.tasks.status', $task->id) }}" class="work-form">@csrf
                        <input type="hidden" name="status" value="changes">
                        <x-textarea id="changes-note" name="note" label="Request changes" required maxlength="300" rows="2" help="The assignee sees this and the task goes back to In progress." />
                        <button class="ms-button" type="submit">Request changes</button>
                    </form>
                @endif
            </section>

            <section class="work-card">
                <h2>Description</h2>
                <p class="work-text">{{ $task->description ?: 'No description.' }}</p>
                @if ($task->parent)<p class="work-meta">Sub-task of <a href="{{ route('work.tasks.show', $task->parent->id) }}">{{ $task->parent->title }}</a></p>@endif
            </section>

            @if ($task->subtasks->isNotEmpty())
                <section class="work-card"><h2>Sub-tasks</h2>
                    <ul class="work-list">@foreach ($task->subtasks as $sub)<li><a href="{{ route('work.tasks.show', $sub->id) }}">{{ $sub->title }}</a> <span class="work-meta">{{ $sub->assignee?->name ?? 'Unassigned' }} · {{ $sub->statusLabel() }}</span></li>@endforeach</ul>
                </section>
            @endif

            <section class="work-card" id="files"><h2>Files</h2>
                @forelse ($task->attachments as $file)
                    <p><a href="{{ route('work.files.show', $file->id) }}">{{ $file->name }}</a> <span class="work-meta">{{ number_format($file->size / 1024, 0) }} KB · {{ $file->created_at?->format('M j, g:i A') }}</span></p>
                @empty
                    <p class="work-empty">No files yet.</p>
                @endforelse
                @if ($canAttach)
                    <form method="post" action="{{ route('work.tasks.files', $task->id) }}" enctype="multipart/form-data" class="work-form">@csrf
                        <label class="ms-drop" data-drop for="task-file">
                            <input id="task-file" type="file" name="file" required accept=".{{ implode(',.', $fileTypes) }}">
                            <strong>Add a file</strong><span data-drop-name>Drop it here or click to choose</span>
                        </label>
                        <small class="ms-field__help">PDF, DOCX, XLSX, PPTX, TXT, CSV, PNG, JPG or ZIP, up to 25 MB. Put code in a ZIP file.</small>
                        <button class="ms-button" type="submit">Upload</button>
                    </form>
                @endif
            </section>

            <section class="work-card" id="comments"><h2>Comments</h2>
                @forelse ($task->comments as $comment)
                    <div class="work-message"><p class="work-meta"><strong>{{ $comment->author?->name }}</strong> · {{ $comment->created_at?->format('M j, g:i A') }}</p><p>{{ $comment->body }}</p></div>
                @empty
                    <p class="work-empty">No comments yet.</p>
                @endforelse
                <form method="post" action="{{ route('work.tasks.comments', $task->id) }}" class="work-form">@csrf
                    <x-textarea id="comment-body" name="body" label="Comment" required maxlength="2000" rows="3" :help="'Mention a teammate with @ and their name, like @'.$example.'.'" />
                    <button class="ms-button ms-button--primary" type="submit">Post comment</button>
                </form>
            </section>
        </div>

        <aside class="work-task-aside">
            <section class="work-card"><h2>Details</h2>
                <dl class="work-dl">
                    <div><dt>Assignee</dt><dd>{{ $task->assignee?->name ?? 'Unassigned' }}</dd></div>
                    <div><dt>Priority</dt><dd>{{ \App\Models\Task::PRIORITIES[$task->priority] ?? 'Medium' }}</dd></div>
                    <div><dt>Created by</dt><dd>{{ $task->creator?->name ?? 'Unknown' }}</dd></div>
                    <div><dt>Reviewed by</dt><dd>{{ $academic ? ($task->official ? 'Professor or full-review TA' : 'Team leader, then the official task’s reviewer') : 'Team leader' }}</dd></div>
                </dl>
            </section>

            @if ($canEdit)
                <details class="work-card work-new"><summary>Edit task</summary>
                    <form method="post" action="{{ route('work.tasks.update', $task->id) }}" class="work-form">@csrf @method('PATCH')
                        <x-input id="edit-title" name="title" label="Title" required minlength="3" maxlength="150" :value="old('title', $task->title)" />
                        <x-textarea id="edit-description" name="description" label="Description" maxlength="2000" rows="3" :value="old('description', $task->description)" />
                        <x-select id="edit-assignee" name="assignee_id" label="Assignee" placeholder="Unassigned" :selected="old('assignee_id', $task->assignee_id)" :options="$team->members->pluck('name', 'id')->all()" />
                        <x-input id="edit-due" name="due_at" type="datetime-local" label="Due" required :value="old('due_at', $task->due_at?->format('Y-m-d\TH:i'))" />
                        <x-select id="edit-priority" name="priority" label="Priority" :options="\App\Models\Task::PRIORITIES" :selected="old('priority', $task->priority)" />
                        <button class="ms-button ms-button--primary" type="submit">Save</button>
                    </form>
                </details>
            @endif

            @if ($canReport && $task->status !== 'done')
                <a class="ms-button" href="{{ route('work.board', ['project' => $project->id, 'team' => $team->id]) }}#blockers">Report a blocker</a>
            @endif

            <section class="work-card"><h2>History</h2>
                <ol class="work-history">
                    @foreach ($task->history->sortByDesc('id') as $change)
                        <li><strong>{{ $change->user?->name ?? 'Someone' }}</strong> {{ $change->from ? 'moved it from '.(\App\Models\Task::STATUSES[$change->from] ?? $change->from).' to '.(\App\Models\Task::STATUSES[$change->to] ?? $change->to) : 'created it' }}<span class="work-meta">{{ $change->created_at?->format('M j, g:i A') }}@if($change->note && $change->from) · {{ $change->note }}@endif</span></li>
                    @endforeach
                    @if ($task->history->isEmpty())<li class="work-empty">No changes recorded yet.</li>@endif
                </ol>
            </section>
        </aside>
    </div>
    </div>
</div></main>
@endsection
