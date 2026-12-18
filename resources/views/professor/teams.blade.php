@extends('layouts.app')

@section('title', 'Professor Teams')

@push('styles')
    @vite('resources/css/academic-admin.css')
    @vite('resources/css/pages/work.css')
@endpush

@section('page')
<main id="main" class="workspace-page"><div class="workspace-container">
    <header class="workspace-heading">
        <div>
            <p class="projects-eyebrow">{{ $project?->course?->code ?? 'Teams' }}</p>
            <h1>Teams</h1>
            @if ($project && ! $project->isDraft())
                <p>{{ $project->title }} · {{ $min }}–{{ $max }} students per team ·
                    @if ($locked) Formation locked{{ $deadline ? ' on '.$deadline->format('M j') : '' }}. Changes here are professor overrides. @else Formation open until {{ $deadline?->format('M j, g:i A') }}. @endif
                </p>
            @endif
        </div>
        @if ($projects->isNotEmpty())
            <form method="get" action="{{ route('professor.teams.index') }}" class="work-team-pick">
                <label for="project-pick">Project</label>
                <select id="project-pick" name="project" class="ms-input" onchange="this.form.submit()">@foreach ($projects as $option)<option value="{{ $option->id }}" @selected($project && $option->id === $project->id)>{{ $option->title }}{{ $option->isDraft() ? ' (Draft)' : '' }}</option>@endforeach</select>
                <noscript><button class="ms-button">Open</button></noscript>
            </form>
        @endif
    </header>

    @if (session('status'))<p class="workspace-flash" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="workspace-error" role="alert">{{ $errors->first() }}</p>@endif

    @if (! $project)
        <section class="workspace-card"><h2>No published projects</h2><p>Publish an academic project to manage its teams here.</p></section>
    @elseif ($project->isDraft())
        <section class="workspace-card"><h2>Publish this project to manage teams</h2><p>Teams become available after publishing.</p><a href="{{ route('professor.projects.edit', $project) }}">Edit project</a></section>
    @else
    <section class="workspace-section workspace-card" id="create-team">
        <h2>Create a team</h2>
        <p>Create a team first, then choose it beside each unassigned student below.</p>
        <form method="post" action="{{ route('professor.teams.create', $project->id) }}" class="work-form">@csrf
            <label for="new-team-name" class="ms-field__label">Team name (optional)</label>
            <input class="ms-input" id="new-team-name" name="name" maxlength="60" placeholder="Leave blank for a default name">
            <button class="ms-button" type="submit">Create team</button>
        </form>
    </section>
    @php($others = fn ($team) => collect($teams)->pluck('model')->reject(fn ($t) => $t->id === $team->id))
    <nav class="work-tabs work-tabs--plain" aria-label="On this page">
        <a href="#teams">Teams <b>{{ count($teams) }}</b></a><a href="#unassigned">Unassigned <b>{{ $unassigned->count() }}</b></a><a href="#leaves">Leave requests <b>{{ $leaves->count() }}</b></a><a href="#ta-issues">TA issues <b>{{ $taIssues->where('status', '!=', 'resolved')->count() }}</b></a>
    </nav>
    <section class="workspace-team-grid" id="teams" aria-label="Project teams">
        @foreach ($teams as $row)
            @php($team = $row['model'])
            <article class="workspace-card">
                <div class="workspace-card-head">
                    <div>
                        <span class="workspace-badge workspace-badge--{{ $row['tone'] }}">{{ $row['tone'] === 'danger' ? 'At risk' : ($row['tone'] === 'warning' ? 'Watch' : 'On track') }}</span>
                        <h2>{{ $team->name }}</h2>
                        <p>{{ $row['open'] }} open tasks · {{ $row['overdue'] }} overdue · {{ $row['blockers'] }} open {{ str('blocker')->plural($row['blockers']) }}</p>
                    </div>
                    <div class="workspace-progress" aria-label="{{ $row['progress'] }}% of tasks done"><strong>{{ $row['progress'] }}%</strong><span><i style="width: {{ $row['progress'] }}%"></i></span></div>
                </div>
                @if ($row['small'])<p class="workspace-danger">Below the minimum of {{ $min }}.</p>@endif

                <div class="workspace-members">
                    @forelse ($team->members as $member)
                        <div class="workspace-member">
                            <div><strong>{{ $member->name }} @if ($team->leader_id === $member->id)<em>Leader</em>@endif</strong><small>{{ $row['workload'][$member->id] ?? 0 }} open {{ str('task')->plural($row['workload'][$member->id] ?? 0) }}</small></div>
                            <details class="work-new"><summary>Manage</summary>
                                @if ($others($team)->isNotEmpty())
                                <form method="post" action="{{ route('professor.teams.members.move', [$team->id, $member->id]) }}" class="work-form">@csrf
                                    <label class="ms-field__label" for="move-{{ $team->id }}-{{ $member->id }}">Move to</label>
                                    <select id="move-{{ $team->id }}-{{ $member->id }}" name="team_id" class="ms-input" required><option value="">Choose a team</option>@foreach ($others($team) as $other)<option value="{{ $other->id }}" @disabled($other->members->count() >= $max)>{{ $other->name }}{{ $other->members->count() >= $max ? ' (full)' : '' }}</option>@endforeach</select>
                                    <label class="workspace-inline"><input type="checkbox" name="confirm" value="1" required> Confirm moving {{ $member->name }}. Open tasks go to the teammate with the lightest workload.</label>
                                    <button class="ms-button" type="submit" @disabled($others($team)->isEmpty())>Move</button>
                                </form>
                                @else
                                    <p>No other teams are available. <a href="#create-team">Create a team</a> to move this student.</p>
                                @endif
                                <form method="post" action="{{ route('professor.teams.members.remove', [$team->id, $member->id]) }}" class="work-form">@csrf
                                    <label class="workspace-inline"><input type="checkbox" name="confirm" value="1" required> Confirm removing {{ $member->name }}. Finished work stays credited.</label>
                                    <button class="ms-button ms-button--danger" type="submit">Remove from team</button>
                                </form>
                            </details>
                        </div>
                    @empty
                        <p class="work-empty">No students yet.</p>
                    @endforelse
                </div>

                <div class="workspace-team-footer">
                    <span>{{ $team->members->count() }} of {{ $max }} seats · <a href="{{ route('teams.github', $team->id) }}">GitHub commits</a></span>
                    @if ($team->members->isNotEmpty())
                        <form method="post" action="{{ route('professor.teams.leader', $team->id) }}">@csrf
                            <label class="workspace-inline">Leader <select name="leader">@foreach ($team->members as $member)<option value="{{ $member->id }}" @selected($team->leader_id === $member->id)>{{ $member->name }}</option>@endforeach</select></label>
                            <button class="workspace-link" type="submit">Save</button>
                        </form>
                    @endif
                </div>

                <details class="work-new" style="margin-top:.8rem"><summary>Rename, merge or split</summary>
                    <form method="post" action="{{ route('professor.teams.rename', $team->id) }}" class="work-form">@csrf
                        <x-input id="rename-{{ $team->id }}" name="name" label="Team name" :value="$team->name" required maxlength="60" />
                        <button class="ms-button" type="submit">Rename</button>
                    </form>
                    @if ($others($team)->isNotEmpty())
                        <form method="post" action="{{ route('professor.teams.merge', $team->id) }}" class="work-form">@csrf
                            <label class="ms-field__label" for="merge-{{ $team->id }}">Merge into {{ $team->name }}</label>
                            <select id="merge-{{ $team->id }}" name="from" class="ms-input">@foreach ($others($team) as $other)<option value="{{ $other->id }}">{{ $other->name }}</option>@endforeach</select>
                            <label class="workspace-inline"><input type="checkbox" name="confirm" value="1" required> Confirm. The other team’s students, tasks and chat join {{ $team->name }}.</label>
                            <button class="ms-button" type="submit">Merge</button>
                        </form>
                    @endif
                    @if ($team->members->count() > 1)
                        <form method="post" action="{{ route('professor.teams.split', $team->id) }}" class="work-form">@csrf
                            <fieldset><legend class="ms-field__label">Move to a new team</legend>
                                @foreach ($team->members as $member)<label class="workspace-inline"><input type="checkbox" name="students[]" value="{{ $member->id }}"> {{ $member->name }}</label>@endforeach
                            </fieldset>
                            <label class="workspace-inline"><input type="checkbox" name="confirm" value="1" required> Confirm the split. Their open tasks move with them.</label>
                            <button class="ms-button" type="submit">Split</button>
                        </form>
                    @endif
                </details>
                <p style="margin-top:.8rem"><a href="{{ route('work.board', ['project' => $project->id, 'team' => $team->id]) }}">Open board, blockers and chat →</a></p>
            </article>
        @endforeach
    </section>

    <section class="workspace-section workspace-card" id="unassigned">
        <div class="workspace-section-head"><div><h2>Unassigned students</h2><p>{{ $project->leftover_mode === 'manual' ? 'Manual mode: you place these students.' : 'Auto mode places these students at the deadline. You can place them now.' }}</p></div>
            <span class="workspace-badge workspace-badge--{{ $unassigned->isEmpty() ? 'success' : 'warning' }}">{{ $unassigned->count() }} {{ str('student')->plural($unassigned->count()) }}</span></div>
        @forelse ($unassigned as $student)
            <form class="workspace-unassigned" method="post" action="{{ route('professor.teams.members.add', $project->id) }}">@csrf
                <div><strong>{{ $student->name }}</strong><small>{{ $student->email }}</small></div>
                <input type="hidden" name="student_id" value="{{ $student->id }}">
                <select name="team_id" class="ms-input" aria-label="Team for {{ $student->name }}" required @disabled(! collect($teams)->contains(fn ($row) => ! $row['full']))>
                    <option value="">Choose a team</option>
                    @foreach ($teams as $row)<option value="{{ $row['model']->id }}" @disabled($row['full'])>{{ $row['model']->name }}{{ $row['full'] ? ' (full)' : '' }}</option>@endforeach
                </select>
                <button class="workspace-link" type="submit" @disabled(! collect($teams)->contains(fn ($row) => ! $row['full']))>Add</button>
            </form>
        @empty
            <p class="workspace-empty">Every student is on a team.</p>
        @endforelse
        @if ($unassigned->isNotEmpty())
            <form method="post" action="{{ route('professor.teams.auto-place', $project->id) }}">@csrf<button class="ms-button" type="submit">Place everyone at random</button></form>
        @endif
    </section>

    @if (collect($teams)->filter(fn ($r) => $r['model']->members->isNotEmpty())->count() > 1)
        <section class="workspace-section workspace-card">
            <div class="workspace-section-head"><div><h2>Swap two students</h2><p>They trade teams. Their open tasks stay with their old teams.</p></div></div>
            <form method="post" action="{{ route('professor.teams.swap', $project->id) }}" class="work-form">@csrf
                <div class="work-form-row">
                    @foreach (['first' => 'Student', 'second' => 'Swap with'] as $field => $label)
                        <div class="ms-field"><label class="ms-field__label" for="swap-{{ $field }}">{{ $label }}</label>
                            <select id="swap-{{ $field }}" name="{{ $field }}" class="ms-input" required>@foreach ($teams as $row)<optgroup label="{{ $row['model']->name }}">@foreach ($row['model']->members as $member)<option value="{{ $member->id }}">{{ $member->name }}</option>@endforeach</optgroup>@endforeach</select></div>
                    @endforeach
                </div>
                <label class="workspace-inline"><input type="checkbox" name="confirm" value="1" required> Confirm the swap.</label>
                <button class="ms-button" type="submit">Swap</button>
            </form>
        </section>
    @endif

    <section class="workspace-section workspace-card" id="leaves">
        <div class="workspace-section-head"><div><h2>Leave requests</h2><p>Students stay on their team until you approve.</p></div><span class="workspace-badge workspace-badge--warning">{{ $leaves->count() }} pending</span></div>
        @forelse ($leaves as $leave)
            <div class="workspace-leave">
                <div><strong>{{ $leave->user->name }} wants to leave {{ $leave->team->name }}</strong><small>“{{ $leave->reason }}” · {{ $leave->created_at?->diffForHumans() }}</small></div>
                <form method="post" action="{{ route('professor.teams.leave-request', $leave->id) }}">@csrf
                    <select name="team_id" aria-label="Where {{ $leave->user->name }} goes"><option value="">Unassigned</option>@foreach ($teams as $row)@if ($row['model']->id !== $leave->team_id)<option value="{{ $row['model']->id }}" @disabled($row['full'])>{{ $row['model']->name }}</option>@endif @endforeach</select>
                    <button class="workspace-link" name="decision" value="approve" type="submit">Approve</button>
                    <button class="workspace-link workspace-danger" name="decision" value="reject" type="submit">Reject</button>
                </form>
            </div>
        @empty
            <p class="workspace-empty">No pending leave requests.</p>
        @endforelse
    </section>

    <section class="workspace-section workspace-card" id="ta-issues">
        <div class="workspace-section-head"><div><h2>Issues from TAs</h2><p>Reports your TAs sent about this project. They see the status you set.</p></div><span class="workspace-badge workspace-badge--warning">{{ $taIssues->where('status', '!=', 'resolved')->count() }} open</span></div>
        @forelse ($taIssues as $issue)
            <div class="workspace-leave">
                <div><strong>{{ $issue->title }}</strong><small>{{ $issue->reporter?->name }}@if($issue->team) · {{ $issue->team->name }}@endif · {{ ucfirst($issue->priority) }} · {{ $issue->created_at?->format('M j, g:i A') }}</small><small>{{ $issue->description }}</small>
                    @foreach ($issue->comments as $comment)<small>{{ $comment->author?->name }}: {{ $comment->body }}</small>@endforeach
                </div>
                <form method="post" action="{{ route('professor.ta-issues.update', $issue->id) }}">@csrf
                    <select name="status" aria-label="Status of {{ $issue->title }}">@foreach (['open' => 'Open', 'reviewing' => 'Reviewing', 'in_progress' => 'In progress', 'resolved' => 'Resolved'] as $value => $label)<option value="{{ $value }}" @selected($issue->status === $value)>{{ $label }}</option>@endforeach</select>
                    <button class="workspace-link" type="submit">Update</button>
                </form>
            </div>
        @empty
            <p class="workspace-empty">No issues from TAs.</p>
        @endforelse
    </section>
    @endif
</div></main>
@endsection
