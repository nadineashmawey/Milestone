@extends('layouts.app')

@section('title', 'Issues')

@push('styles')
    @vite('resources/css/pages/work.css')
@endpush

@section('page')
<main id="main" class="work-page"><div class="work-container">
    <header class="work-heading"><div><p class="work-eyebrow">Teaching assistant</p><h1>Issues</h1><p>Report a problem to the professor and follow its status.</p></div></header>

    @if (session('status'))<x-alert tone="success" :title="session('status')" />@endif
    @if ($errors->any())<x-alert tone="error" :title="$errors->first()" />@endif

    @if ($projects->isNotEmpty())
        <details class="work-card work-new" @if($errors->any()) open @endif><summary>＋ Report an issue</summary>
            <form method="post" action="{{ route('ta.issues.store') }}" class="work-form">@csrf
                <div class="work-form-row">
                    <div class="ms-field"><label class="ms-field__label" for="issue-project">Project</label><select id="issue-project" name="project_id" class="ms-input" required>@foreach ($projects as $project)<option value="{{ $project->id }}" @selected((int) old('project_id') === $project->id)>{{ $project->title }}</option>@endforeach</select></div>
                    <div class="ms-field"><label class="ms-field__label" for="issue-team">Team (optional)</label><select id="issue-team" name="team_id" class="ms-input"><option value="">Whole project</option>@foreach ($projects as $project)<optgroup label="{{ $project->title }}">@foreach ($project->teams as $team)<option value="{{ $team->id }}" @selected((int) old('team_id') === $team->id)>{{ $team->name }}</option>@endforeach</optgroup>@endforeach</select></div>
                    <x-select id="issue-priority" name="priority" label="Priority" :options="['low' => 'Low', 'medium' => 'Medium', 'high' => 'High']" :selected="old('priority', 'medium')" />
                </div>
                <x-input id="issue-title" name="title" label="Title" required maxlength="160" :value="old('title')" />
                <x-textarea id="issue-description" name="description" label="Description" required minlength="10" maxlength="3000" rows="4" :value="old('description')" />
                <button class="ms-button ms-button--primary" type="submit">Send to the professor</button>
            </form>
        </details>
    @endif

    @forelse ($issues as $issue)
        <article class="work-card">
            <div class="work-flags"><x-badge :tone="['open' => 'danger', 'reviewing' => 'warning', 'in_progress' => 'info', 'resolved' => 'success'][$issue->status] ?? 'neutral'">{{ ucfirst(str_replace('_', ' ', $issue->status)) }}</x-badge><x-badge>{{ ucfirst($issue->priority) }} priority</x-badge></div>
            <h3 style="margin:.5rem 0 .2rem">{{ $issue->title }}</h3>
            <p class="work-meta">{{ $issue->project->title }}@if($issue->team) · {{ $issue->team->name }}@endif · Reported {{ $issue->created_at?->format('M j, Y g:i A') }}</p>
            <p class="work-text">{{ $issue->description }}</p>
            @foreach ($issue->comments as $comment)<div class="work-message"><p class="work-meta"><strong>{{ $comment->author?->name }}</strong> · {{ $comment->created_at?->format('M j, g:i A') }}</p><p>{{ $comment->body }}</p></div>@endforeach
            <form method="post" action="{{ route('ta.issues.comment', $issue->id) }}" class="work-form work-chat-form">@csrf
                <label class="ms-field__label" for="ic-{{ $issue->id }}">Add a comment</label>
                <textarea id="ic-{{ $issue->id }}" name="body" class="ms-input ms-textarea" rows="2" maxlength="1000" required></textarea>
                <button class="ms-button" type="submit">Comment</button>
            </form>
        </article>
    @empty
        <section class="work-card"><h2>No issues reported</h2><p class="work-note">{{ $projects->isEmpty() ? 'You can report issues once you’re assigned to a project.' : 'Issues you report to a professor will appear here with their status.' }}</p></section>
    @endforelse
</div></main>
@endsection
