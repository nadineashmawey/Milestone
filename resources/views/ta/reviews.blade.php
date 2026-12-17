@extends('layouts.app')

@section('title', 'Review queue')

@push('styles')
    @vite('resources/css/pages/work.css')
@endpush

@section('page')
<main id="main" class="work-page"><div class="work-container">
    <header class="work-heading"><div><p class="work-eyebrow">Teaching assistant</p><h1>Review queue</h1><p>Submissions on your assigned projects, soonest deadline first. You write feedback; only the professor grades.</p></div></header>

    <form method="get" action="{{ route('ta.reviews') }}" class="work-card work-form-row">
        <div class="ms-field"><label class="ms-field__label" for="f-status">Status</label>
            <select id="f-status" name="status" class="ms-input"><option value="">Waiting for review</option>@foreach (['Submitted', 'TA reviewed', 'Needs resubmission', 'Approved', 'Graded'] as $status)<option @selected(($filters['status'] ?? '') === $status)>{{ $status }}</option>@endforeach</select></div>
        <div class="ms-field"><label class="ms-field__label" for="f-project">Project</label>
            <select id="f-project" name="project" class="ms-input"><option value="">All projects</option>@foreach ($projects as $project)<option value="{{ $project->id }}" @selected((int) ($filters['project'] ?? 0) === $project->id)>{{ $project->title }}</option>@endforeach</select></div>
        <div class="ms-field"><label class="ms-field__label" for="f-team">Team</label>
            <select id="f-team" name="team" class="ms-input"><option value="">All teams</option>@foreach ($projects as $project)<optgroup label="{{ $project->title }}">@foreach ($project->teams as $team)<option value="{{ $team->id }}" @selected((int) ($filters['team'] ?? 0) === $team->id)>{{ $team->name }}</option>@endforeach</optgroup>@endforeach</select></div>
        <div class="ms-field"><label class="ms-field__label" for="f-milestone">Milestone</label>
            <select id="f-milestone" name="milestone" class="ms-input"><option value="">All milestones</option>@foreach ($projects as $project)<optgroup label="{{ $project->title }}">@foreach ($project->milestones as $milestone)<option value="{{ $milestone->id }}" @selected((int) ($filters['milestone'] ?? 0) === $milestone->id)>{{ $milestone->name }}</option>@endforeach</optgroup>@endforeach</select></div>
        <button class="ms-button" type="submit">Filter</button>
    </form>

    @forelse ($submissions as $submission)
        <a class="work-row" href="{{ route('ta.submissions.show', $submission->id) }}">
            <span><strong>{{ $submission->team->name }} · {{ $submission->milestone->name }}</strong><span class="work-meta">{{ $submission->team->project->title }}</span></span>
            <span class="work-meta">Due {{ $due($submission)?->format('D, M j · g:i A') }}</span>
            <span><x-badge :tone="['Submitted' => 'info', 'Needs resubmission' => 'warning', 'TA reviewed' => 'review', 'Approved' => 'success', 'Graded' => 'success'][$submission->status] ?? 'neutral'">{{ $submission->status }}</x-badge></span>
        </a>
    @empty
        <section class="work-card"><h2>Nothing to review</h2><p class="work-note">New submissions on your projects will appear here.</p></section>
    @endforelse
</div></main>
@endsection
