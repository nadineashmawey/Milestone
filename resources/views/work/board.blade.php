@extends('layouts.app')

@section('title', $team->name.' board · '.$project->title)

@push('styles')
    @vite(['resources/css/pages/work.css', 'resources/js/pages/board.js'])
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
            <div id="work-summary" data-live>
            <p>{{ $summary['done'] }} of {{ $summary['total'] }} tasks done · {{ $summary['blocked'] }} blocked · {{ $summary['overdue'] }} overdue · {{ $summary['unassigned'] }} unassigned</p>
            <div class="work-progress" role="img" aria-label="{{ $summary['percent'] }}% of tasks done"><span style="width: {{ $summary['percent'] }}%"></span></div>
            </div>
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

    <div id="work-alerts" class="work-alerts" data-live role="status">
        @if (session('status'))<x-alert tone="success" :title="session('status')" />@endif
        @if ($errors->any())<x-alert tone="error" :title="$errors->first()" />@endif
    </div>

    <section id="board" class="work-section" aria-labelledby="board-title">
        <div class="work-section-head">
            <div><h2 id="board-title">Board</h2><p>Four columns. Changes requested, Blocked and Overdue show as flags on a card.
                @if ($academic) Only the professor or a full-review TA marks an official task Done. @else The team leader reviews work and marks it Done. @endif</p></div>
        </div>

        @if ($creation['official'] || $creation['subtask'] || $creation['own'])
            <details class="work-card work-new" @if($errors->hasAny(['title', 'assignee_id', 'parent_id', 'due_at'])) open @endif>
                <summary>＋ {{ $creation['official'] ? 'New official task' : ($academic ? 'New sub-task' : 'New task') }}</summary>
                <form method="post" action="{{ route('work.tasks.store', [$project->id, $team->id]) }}" class="work-form">@csrf
                    <x-input id="task-title" name="title" label="Title" required minlength="3" maxlength="150" :value="old('title')" help="3 to 150 characters" />
                    <x-textarea id="task-description" name="description" label="Description (optional)" maxlength="2000" rows="3" :value="old('description')" />
                    <div class="work-form-row">
                        @if ($creation['any_assignee'])
                            <x-select id="task-assignee" name="assignee_id" label="Assignee" placeholder="Unassigned" :selected="old('assignee_id')" :options="$team->members->pluck('name', 'id')->all()" />
                        @else
                            <p class="work-note">The task is assigned to you.</p>
                        @endif
                        <x-input id="task-due" name="due_at" type="datetime-local" label="Due" required :value="old('due_at')" />
                        <x-select id="task-priority" name="priority" label="Priority" :options="\App\Models\Task::PRIORITIES" :selected="old('priority', 'medium')" />
                        @if ($academic && ! $creation['official'])
                            <x-select id="task-parent" name="parent_id" label="Under official task" placeholder="Pick a task" required :selected="old('parent_id')" :options="$parents->pluck('title', 'id')->all()" />
                        @elseif ($creation['subtask'] && $parents->isNotEmpty() || (! $academic && $creation['subtask']))
                            <x-select id="task-parent" name="parent_id" label="Sub-task of (optional)" placeholder="None" :selected="old('parent_id')" :options="($academic ? $parents : $columns->flatMap(fn ($c) => $c['tasks'])->whereNull('parent_id'))->pluck('title', 'id')->all()" />
                        @endif
                    </div>
                    @if ($academic && ! $creation['official'] && $parents->isEmpty())<p class="work-note">There are no official tasks yet. Sub-tasks go under one, once the professor adds it.</p>@endif
                    <button class="ms-button ms-button--primary" type="submit">Add task</button>
                </form>
            </details>
        @endif

        <div id="work-columns" data-live>
        @if ($summary['total'] === 0)
            <x-empty-state title="No tasks yet.">
                <p>{{ $creation['official'] || $creation['own'] || $creation['any_assignee'] ? 'Add the first one above. It starts in To do.' : ($academic ? 'The professor adds the official tasks. You’ll get a notification when the first one is here.' : 'The team leader adds the first one.') }}</p>
            </x-empty-state>
        @else
        <div class="work-column-tabs" role="group" aria-label="Column to show">
            @foreach ($columns as $status => $column)<button type="button" data-column-tab="{{ $status }}" aria-pressed="false">{{ $column['label'] }} <b>{{ $column['tasks']->count() }}</b></button>@endforeach
        </div>
        <div class="work-columns">
            @foreach ($columns as $status => $column)
                <section class="work-column" data-column="{{ $status }}" aria-labelledby="col-{{ $status }}">
                    <h3 id="col-{{ $status }}">{{ $column['label'] }} <span>{{ $column['tasks']->count() }}</span></h3>
                    @forelse ($column['tasks'] as $task)
                        @php($moves = $board->moves($user, $role, $task))
                        <article class="work-task @if($task->isOverdue($now)) is-overdue @endif" data-task-card="{{ $task->id }}" draggable="{{ array_diff($moves, ['changes']) ? 'true' : 'false' }}">
                            <div class="work-flags">
                                @if ($task->official)<x-badge tone="info">Official</x-badge>@endif
                                @if ($task->parent)<x-badge>Sub-task</x-badge>@endif
                                @if ($task->changes_requested)<x-badge tone="warning">Changes requested</x-badge>@endif
                                @if ($task->blocked && $task->status !== 'done')<x-badge tone="danger">Blocked</x-badge>@endif
                                @if ($task->isOverdue($now))<x-badge tone="danger">Overdue</x-badge>@endif
                            </div>
                            <h4><a href="{{ route('work.tasks.show', $task->id) }}" data-task-link="{{ $task->id }}">{{ $task->title }}</a></h4>
                            @if ($task->parent)<p class="work-sub">Under “{{ $task->parent->title }}”</p>@endif
                            <p class="work-meta">{{ $task->assignee?->name ?? 'Unassigned' }} · {{ \App\Models\Task::PRIORITIES[$task->priority] ?? 'Medium' }}@if($task->due_at) · Due {{ $task->due_at->format('M j, g:i A') }}@endif</p>
                            <p class="work-meta">{{ $task->comments_count }} {{ str('comment')->plural($task->comments_count) }} · {{ $task->attachments_count }} {{ str('file')->plural($task->attachments_count) }}@if($task->subtasks_count) · {{ $task->subtasks_count }} sub-{{ str('task')->plural($task->subtasks_count) }}@endif</p>
                            @if ($moves)
                                <div class="work-moves">
                                    @foreach ($moves as $to)
                                        @if ($to === 'changes')
                                            <a class="ms-button" href="{{ route('work.tasks.show', $task->id) }}#review" data-task-link="{{ $task->id }}">Request changes</a>
                                        @else
                                            <form method="post" action="{{ route('work.tasks.status', $task->id) }}">@csrf<input type="hidden" name="status" value="{{ $to }}"><button class="ms-button {{ $to === 'done' ? 'ms-button--primary' : '' }}" type="submit">{{ ['to_do' => '← To do', 'in_progress' => $task->status === 'to_do' ? 'Start →' : ($task->status === 'done' ? 'Reopen' : '← In progress'), 'in_review' => 'Send for review →', 'done' => 'Mark done ✓'][$to] }}</button></form>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                        </article>
                    @empty
                        <p class="work-empty">Nothing here.</p>
                    @endforelse
                </section>
            @endforeach
        </div>
        @endif
        </div>
    </section>

    <section id="blockers" class="work-section" aria-labelledby="blockers-title">
        <div class="work-section-head"><div><h2 id="blockers-title">Blockers</h2><p>{{ $academic ? 'Reported problems go to the TAs and professor, who acknowledge, answer or resolve them.' : 'Reported problems go to the team leader.' }}</p></div></div>
        @if ($canReport)
            <details class="work-card work-new" @if($errors->hasAny(['category', 'description', 'task_id'])) open @endif>
                <summary>＋ Report a blocker</summary>
                <form method="post" action="{{ route('work.blockers.store', [$project->id, $team->id]) }}" class="work-form">@csrf
                    <div class="work-form-row">
                        <x-select id="blocker-category" name="category" label="Kind" placeholder="Pick one" required :selected="old('category')" :options="\App\Models\Blocker::CATEGORIES" />
                        <x-select id="blocker-task" name="task_id" label="Task (optional)" placeholder="Not about one task" :selected="old('task_id')" :options="$columns->flatMap(fn ($c) => $c['tasks'])->where('status', '!=', 'done')->pluck('title', 'id')->all()" />
                    </div>
                    <x-textarea id="blocker-description" name="description" label="What’s blocking you?" required minlength="20" maxlength="2000" rows="3" :value="old('description')" help="At least 20 characters" />
                    <button class="ms-button ms-button--primary" type="submit">Send blocker</button>
                </form>
            </details>
        @endif
        <div id="work-blockers" class="work-section" data-live>
        @forelse ($blockers as $blocker)
            <article class="work-card work-blocker">
                <div class="work-flags"><x-badge :tone="['open' => 'danger', 'acknowledged' => 'warning', 'resolved' => 'success'][$blocker->status]">{{ \App\Models\Blocker::STATUSES[$blocker->status] }}</x-badge><x-badge>{{ \App\Models\Blocker::CATEGORIES[$blocker->category] ?? $blocker->category }}</x-badge>@if($blocker->task)<x-badge tone="info">{{ $blocker->task->title }}</x-badge>@endif</div>
                <p>{{ $blocker->description }}</p>
                <p class="work-meta">{{ $blocker->reporter?->name }} · {{ $blocker->created_at?->format('M j, g:i A') }}</p>
                @if ($blocker->response)<blockquote><strong>{{ $blocker->responder?->name }}:</strong> {{ $blocker->response }}</blockquote>@endif
                @if ($canAnswer)
                    <form method="post" action="{{ route('work.blockers.answer', $blocker->id) }}" class="work-form work-answer">@csrf
                        @if ($blocker->status !== 'resolved')
                            <label class="ms-field__label" for="response-{{ $blocker->id }}">Response</label>
                            <textarea id="response-{{ $blocker->id }}" name="response" class="ms-input ms-textarea" rows="2" maxlength="2000"></textarea>
                            <div class="work-moves">
                                @if ($blocker->status === 'open')<button class="ms-button" name="action" value="acknowledge">Acknowledge</button>@endif
                                <button class="ms-button" name="action" value="respond">Send response</button>
                                <button class="ms-button ms-button--primary" name="action" value="resolve">Resolve</button>
                            </div>
                        @else
                            <button class="ms-button" name="action" value="reopen">Reopen</button>
                        @endif
                    </form>
                @endif
            </article>
        @empty
            <p class="work-empty">No blockers reported. {{ $canReport ? 'If something stops your work, report it above.' : '' }}</p>
        @endforelse
        </div>
    </section>

    <section id="chat" class="work-section" aria-labelledby="chat-title">
        <div class="work-section-head"><div><h2 id="chat-title">Project chat</h2><p>{{ $academic ? 'Visible to '.$team->name.', its TAs and the professor. There are no private messages.' : 'Visible to everyone on the project.' }}</p></div></div>
        <div id="work-chat" class="work-card work-chat" data-live aria-live="polite" tabindex="0" role="log" aria-label="Messages">
            @forelse ($messages as $message)
                <div class="work-message @if($message->broadcast) is-broadcast @endif @if($message->user_id === $user->id) is-mine @endif">
                    <p class="work-meta"><strong>{{ $message->author?->name }}</strong>@if($message->broadcast) · Broadcast @endif · {{ $message->created_at?->format('M j, g:i A') }}</p>
                    <p>{{ $message->body }}</p>
                </div>
            @empty
                <p class="work-empty">No messages yet. Say hello.</p>
            @endforelse
        </div>
        <form method="post" action="{{ route('work.messages.store', [$project->id, $team->id]) }}" class="work-form work-chat-form">@csrf
            <label class="ms-field__label" for="chat-body">Message</label>
            <textarea id="chat-body" name="body" class="ms-input ms-textarea" rows="2" maxlength="2000" required placeholder="Write to the team. Use @name to mention someone."></textarea>
            <button class="ms-button ms-button--primary" type="submit">Send</button>
        </form>
        @if ($canBroadcast)
            <details class="work-card work-new">
                <summary>📣 Broadcast to the project or class</summary>
                <form method="post" action="{{ route('work.broadcast', $project->id) }}" class="work-form">@csrf
                    <x-textarea id="broadcast-body" name="body" label="Message" required maxlength="2000" rows="3" />
                    <x-select id="broadcast-scope" name="scope" label="Send to" :options="['project' => 'Everyone on '.$project->title, 'course' => 'All my projects in '.($project->course?->code ?? 'this course')]" />
                    <button class="ms-button ms-button--primary" type="submit">Send broadcast</button>
                </form>
            </details>
        @endif
    </section>

    <dialog class="work-panel" data-task-panel aria-label="Task">
        <div class="work-panel-head"><a data-task-panel-page href="{{ route('work.board', $project->id) }}">Open the full page</a><button type="button" class="ms-button ms-button--small" data-task-panel-close>Close</button></div>
        <div class="work-alerts" data-task-panel-alerts role="status"></div>
        <div data-task-panel-body></div>
    </dialog>
</div></main>
@endsection
