@extends('layouts.ta')

@section('title', 'TA Assignments')

@push('styles')
    <link rel="stylesheet" href="{{ route('ta.assets.css', ['path' => 'pages/ta-invitations.css']) }}">
@endpush

@section('content')
<x-ta.page-header title="Project assignments" description="Professor assignments appear automatically. No acceptance is required.">
    <span class="badge info">{{ $projects->count() }} active {{ \Illuminate\Support\Str::plural('assignment', $projects->count()) }}</span>
</x-ta.page-header>
<section id="assignmentContent">
    <aside class="assignment-note">Assignment access is controlled by the supervising professor. Access changes take effect immediately and never grant final-grade authority.</aside>
    @if ($projects->isEmpty())
        <section class="card state-card"><span class="state-icon">0</span><h2>No active assignments</h2><p>Projects assigned by your professors will appear here.</p></section>
    @else
        <section class="assignment-list">
            @foreach ($projects as $project)
                @php
                    $assignment = $project->assignedTAs->first();
                    $permission = $assignment?->pivot?->permission ?? 'comment';
                    $teams = $project->teams->pluck('name')->join(', ');
                    $assignedAt = $assignment?->pivot?->created_at ?? $project->created_at;
                @endphp
                <article class="card assignment-card">
                    <header><div><span class="badge success">Active</span><h2>{{ $project->title }}</h2><p>{{ $project->course?->label() ?? 'Independent project' }} · {{ $project->course?->semester ?? '' }} · Assigned by {{ $project->professor?->name ?? 'Professor' }}</p></div><span class="assignment-icon">TA</span></header>
                    <div class="assignment-details">
                        <div><small>ACCESS</small><strong>{{ $permission === 'review' ? 'Full review' : 'Comment only' }}</strong><p>{{ $permission === 'review' ? 'Comment, save drafts, and record review outcomes.' : 'Leave feedback without recording an outcome.' }}</p></div>
                        <div><small>ASSIGNED TEAMS</small><strong>{{ $teams ?: 'No teams yet' }}</strong><p>Teams currently in this assigned project.</p></div>
                        <div><small>ASSIGNED</small><strong>{{ $assignedAt?->format('F j, Y') ?? 'Date unavailable' }}</strong><p>Project access remains active until removed.</p></div>
                    </div>
                    <footer><span>Final grades remain professor-only.</span><a class="btn" href="{{ route('ta.reviews', ['project' => $project->id]) }}">{{ $permission === 'review' ? 'Open reviews' : 'Open comments' }}</a></footer>
                </article>
            @endforeach
        </section>
    @endif
    <section class="card access-history"><h2>Recent access changes</h2>
        @forelse ($history as $event)
            <div class="history-row"><span><strong>{{ str($event->action)->after('ta.assignment.')->replace('.', ' ')->headline() }}</strong><small>{{ \Illuminate\Support\Carbon::parse($event->created_at)->format('F j, Y') }}</small></span><span class="badge neutral">Recorded</span></div>
        @empty
            <p>No recent access changes.</p>
        @endforelse
    </section>
</section>
<section class="card state-card" id="assignmentState" hidden></section>
@endsection

@push('scripts')
    <script>window.taDashboardUrl = @json(route('ta.dashboard'));</script>
    <script src="{{ route('ta.assets.js', ['path' => 'pages/ta-invitations.js']) }}"></script>
@endpush
