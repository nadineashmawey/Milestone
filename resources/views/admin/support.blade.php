@extends('layouts.admin')

@section('title', 'Support session')

@section('content')
<x-admin.page-header eyebrow="Admin · Read-only support session" :title="$project->title" :description="$session->reason.': '.$session->details">
    <form method="POST" action="{{ route('admin.support.end', $session) }}">@csrf<button class="btn" type="submit">End session</button></form>
</x-admin.page-header>
<x-alert tone="info" title="This visit is logged">Nothing can be changed here. Grades, feedback, files and chat are not shown. Access ends at {{ $session->expires_at->display('g:i A') }}.</x-alert>
<section class="card support-block" aria-labelledby="support-facts">
    <h2 id="support-facts">Project</h2>
    <dl class="support-facts">
        @foreach ([
            'Type' => ucfirst($project->type), 'Status' => $project->trashed() ? 'Soft deleted' : $project->statusLabel(),
            'Course' => $project->course?->label() ?? 'None', 'Owner' => $project->professor?->name ?? $project->owner?->name ?? 'None',
            'TAs' => $project->teachingAssistants->whereNull('pivot.revoked_at')->pluck('name')->join(', ') ?: 'None',
            'Published' => $project->published_at?->display('F j, Y') ?? 'Not published',
        ] as $label => $value)
            <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
        @endforeach
    </dl>
</section>
<section class="card support-block" aria-labelledby="support-teams">
    <h2 id="support-teams">Teams</h2>
    @forelse ($project->teams as $team)
        <article class="support-team">
            <h3>{{ $team->name }}</h3>
            <p>{{ $team->members->map(fn ($member) => $member->name.($member->id === $team->leader_id ? ' (leader)' : ''))->join(', ') ?: 'No members' }}</p>
            <small>{{ $team->tasks->where('status', 'done')->count() }} of {{ $team->tasks->count() }} tasks done</small>
        </article>
    @empty
        <p>No teams yet.</p>
    @endforelse
</section>
<section class="card support-block" aria-labelledby="support-milestones">
    <h2 id="support-milestones">Milestones</h2>
    <ul>@forelse ($project->milestones as $milestone)<li>{{ $milestone->name }}: {{ $milestone->due_at?->display('D, M j, Y · g:i A') ?? 'No deadline' }}</li>@empty<li>No milestones.</li>@endforelse</ul>
</section>
<section class="card support-block" aria-labelledby="support-history">
    <h2 id="support-history">Recent changes to this project</h2>
    <ul>@forelse ($history as $entry)<li>{{ $entry->created_at->display('M j, g:i A') }}: {{ $entry->actor?->name ?? 'System' }}, {{ str($entry->action)->replace(['.', '_'], ' ') }}</li>@empty<li>Nothing recorded.</li>@endforelse</ul>
</section>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ route('admin.assets.css', ['path' => 'pages/admin-support.css']) }}">
@endpush
