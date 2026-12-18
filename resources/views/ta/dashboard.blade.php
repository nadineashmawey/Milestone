@extends('layouts.app')

@section('title', 'TA Dashboard')

@push('styles')
    @vite('resources/css/pages/work.css')
@endpush

@section('page')
<main id="main" class="work-page"><div class="work-container">
    <header class="work-heading">
        <div><p class="work-eyebrow">Teaching assistant</p><h1>Hello, {{ strtok(auth()->user()->name, ' ') }}</h1>
            <p>Only Academic Projects you’re explicitly assigned to appear here. Being on a course alone gives no project access.</p></div>
        <a class="ms-button ms-button--primary" href="{{ route('ta.reviews') }}">Open review queue →</a>
    </header>

    @if ($projects->isEmpty())
        <section class="work-card" data-tour-start><h2>No assigned projects yet</h2><p class="work-note">When a professor assigns you to a project, its teams, deadlines and reviews show up here. See <a href="{{ route('ta.assignments') }}">Assignments</a> for your courses and projects.</p></section>
    @else
        <div class="work-form-row" style="align-items: stretch" data-tour-start>
            <section class="work-card"><h2>Waiting for review</h2><p class="work-heading" style="margin:0"><strong style="font-size:2rem">{{ $queue->count() }}</strong></p><p class="work-meta">{{ $reviewTasks->count() }} tasks in review · {{ $overdueTasks }} overdue tasks</p></section>
            <section class="work-card"><h2>Open blockers</h2><p style="margin:0"><strong style="font-size:2rem">{{ $blockers->count() }}</strong></p><p class="work-meta">Reported by students on your teams</p></section>
            <section class="work-card"><h2>Your open issues</h2><p style="margin:0"><strong style="font-size:2rem">{{ $issues->count() }}</strong></p><p class="work-meta"><a href="{{ route('ta.issues') }}">Report or follow an issue</a></p></section>
        </div>

        <section class="work-section"><div class="work-section-head"><h2>Assigned projects</h2></div>
            @foreach ($projects as $row)
                @php($project = $row['model'])
                <article class="work-card">
                    <div class="work-flags"><x-badge tone="info">{{ $row['permission'] }}</x-badge><x-badge>{{ $project->course?->code }}</x-badge></div>
                    <h3 style="margin:.5rem 0 .2rem">{{ $project->title }}</h3>
                    <p class="work-meta">{{ $project->professor?->name }} · {{ $project->teams->count() }} {{ str('team')->plural($project->teams->count()) }}</p>
                    <div class="work-moves">@foreach ($project->teams as $team)<a class="ms-button" href="{{ route('work.board', ['project' => $project->id, 'team' => $team->id]) }}">{{ $team->name }} · {{ $team->members->count() }}</a>@endforeach</div>
                </article>
            @endforeach
        </section>

        <div class="work-task-grid">
            <section class="work-card"><h2>Deadlines this week and overdue</h2>
                @forelse ($deadlines as $row)
                    <p><strong>{{ $row['team']->name }} · {{ $row['milestone']->name }}</strong> <span class="work-meta">{{ $row['project']->title }} · {{ $row['due']?->format('D, M j · g:i A') }} · {{ $row['status'] }}</span> @if ($row['overdue'])<x-badge tone="danger">Overdue</x-badge>@endif</p>
                @empty
                    <p class="work-empty">Nothing due in the next 7 days.</p>
                @endforelse
            </section>
            <section class="work-card"><h2>Notifications</h2>
                @forelse ($notifications as $note)
                    <p><a href="{{ $note->data['url'] ?? '#' }}">{{ $note->data['message'] ?? 'Update' }}</a> <span class="work-meta">{{ $note->created_at?->diffForHumans() }}</span></p>
                @empty
                    <p class="work-empty">You’re all caught up.</p>
                @endforelse
            </section>
        </div>

        <div class="work-task-grid">
            <section class="work-card"><h2>Review queue</h2>
                @forelse ($queue as $submission)
                    <p><a href="{{ route('ta.submissions.show', $submission->id) }}">{{ $submission->team->name }} · {{ $submission->milestone->name }}</a> <span class="work-meta">{{ $submission->team->project->title }} · {{ $submission->status }}</span></p>
                @empty
                    <p class="work-empty">No submissions waiting.</p>
                @endforelse
            </section>
            <section class="work-card"><h2>Blockers</h2>
                @forelse ($blockers as $blocker)
                    <p><a href="{{ route('work.board', ['project' => $blocker->team->project_id, 'team' => $blocker->team_id]) }}#blockers">{{ str($blocker->description)->limit(70) }}</a> <span class="work-meta">{{ $blocker->reporter?->name }} · {{ $blocker->team->name }} · {{ \App\Models\Blocker::STATUSES[$blocker->status] }}</span></p>
                @empty
                    <p class="work-empty">No open blockers.</p>
                @endforelse
            </section>
        </div>
    @endif
    <x-tour />
</div></main>
@endsection
