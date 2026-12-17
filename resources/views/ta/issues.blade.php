@extends('layouts.app')

@section('title', 'TA Issues')

@push('styles')
    @vite('resources/css/pages/ta-issues.css')
@endpush

@section('content')
    @php
        $selected = $issues->firstWhere('id', request('issue')) ?? $issues->first();
        $issuePayload = $issues->map(fn ($issue) => [
            'id' => $issue->id, 'title' => $issue->title, 'description' => $issue->description,
            'priority' => $issue->priority, 'status' => $issue->status,
            'project' => $issue->project->title, 'reporter' => $issue->reporter->name,
            'date' => $issue->created_at->format('M j, Y · g:i A'),
            'comments' => $issue->comments->map(fn ($comment) => [
                'author' => $comment->author->name, 'body' => $comment->body,
                'date' => $comment->created_at->format('M j, g:i A'),
            ])->values(),
        ])->values();
    @endphp
    <div class="ta-issues" data-issues-app>
        <div class="issues-heading"><p class="issues-eyebrow">Teaching assistant workspace</p><x-page-header title="Issues" description="Report project problems directly to the supervising professor."><x-button type="button" id="focus-report">＋ Report issue</x-button></x-page-header></div>
        @if (session('status')) <p class="issues-toast" role="status">{{ session('status') }}</p> @endif
        <div class="issues-layout">
            <section class="issues-list-panel" id="reported-issues" aria-labelledby="issues-list-title">
                <div class="issues-panel-heading"><div><h2 id="issues-list-title">Reported issues</h2><p>Status is updated by the professor.</p></div><span class="issues-total" data-issue-count>{{ $issues->count() }} issues</span></div>
                <details class="issues-filter-disclosure"><summary>Search and filter issues</summary><div class="issues-toolbar" role="search">
                    <label class="issues-search"><span class="sr-only">Search issues</span><span aria-hidden="true">⌕</span><input type="search" id="issue-search" placeholder="Search issues…" autocomplete="off"></label>
                    <label class="issues-filter"><span class="sr-only">Filter by status</span><select id="status-filter" aria-label="Filter by status"><option value="all">All statuses</option><option value="reviewing">Professor reviewing</option><option value="in-progress">In progress</option><option value="resolved">Resolved</option></select></label>
                    <label class="issues-filter"><span class="sr-only">Filter by priority</span><select id="priority-filter" aria-label="Filter by priority"><option value="all">All priorities</option><option value="high">High priority</option><option value="medium">Medium priority</option><option value="low">Low priority</option></select></label>
                </div></details>
                <div class="issues-content"><div class="issues-list" role="list" aria-label="Reported issues" data-issue-list></div><p class="issues-empty" data-empty-state {{ $issues->isEmpty() ? '' : 'hidden' }}>No issues match these filters.</p>
                    <aside class="issue-detail" aria-live="polite" aria-labelledby="detail-title" data-issue-detail>
                        @if ($selected)
                            <div class="detail-heading"><div><p class="issues-eyebrow" data-detail-project>{{ strtoupper($selected->project->title) }}</p><h2 id="detail-title" data-detail-title>{{ $selected->title }}</h2></div><button class="issues-close-detail" type="button" aria-label="Close issue details">×</button></div>
                            <div class="detail-badges"><span data-detail-status><x-badge tone="warning">Professor reviewing</x-badge></span><span data-detail-priority><x-badge tone="warning">{{ ucfirst($selected->priority) }} priority</x-badge></span></div>
                            <dl class="detail-facts"><div><dt>Reported by</dt><dd data-detail-reporter>{{ $selected->reporter->name }} · Teaching assistant</dd></div><div><dt>Team</dt><dd data-detail-team>Project team</dd></div><div><dt>Reported</dt><dd data-detail-date>{{ $selected->created_at->format('M j, Y · g:i A') }}</dd></div></dl>
                            <div class="detail-description"><h3>What happened</h3><p data-detail-description>{{ $selected->description }}</p></div>
                            <div class="detail-updates"><div class="detail-updates__heading"><h3>Updates</h3><span data-comment-count>{{ $selected->comments->count() }} updates</span></div><div class="comment-list" data-comment-list>@foreach ($selected->comments as $comment)<article class="issue-comment"><span class="comment-avatar">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($comment->author->name, 0, 1)) }}</span><div><p><strong>{{ $comment->author->name }}</strong><time>{{ $comment->created_at->format('M j, g:i A') }}</time></p><p>{{ $comment->body }}</p></div></article>@endforeach</div></div>
                            <form class="comment-form" data-comment-form data-url-template="{{ route('ta.issues.comments.store', ['issue' => '__ISSUE__']) }}" method="post" action="{{ route('ta.issues.comments.store', $selected) }}">@csrf<label for="issue-comment">Add an update</label><textarea id="issue-comment" name="body" rows="2" maxlength="1000" placeholder="Share a follow-up with the professor…" required></textarea><div class="comment-form__footer"><span>Visible to the professor</span><x-button type="submit">Add comment</x-button></div></form>
                        @else
                            <div class="issues-empty-detail"><h2>No issue selected</h2><p>Report a project problem to start a conversation with the professor.</p></div>
                        @endif
                    </aside>
                </div>
            </section>
            <section class="report-panel" id="report-form" aria-labelledby="report-title"><div class="report-heading"><span class="report-icon" aria-hidden="true">♧</span><div><h2 id="report-title">Report a problem</h2><p>The project professor receives this report.</p></div></div>
                <form data-report-form method="post" action="{{ route('ta.issues.store') }}">@csrf
                    <label class="issues-field" for="report-project">Project<select id="report-project" name="project_id" required><option value="">Choose a project</option>@foreach ($projects as $project)<option value="{{ $project->id }}" @selected(old('project_id') == $project->id)>{{ $project->title }}</option>@endforeach</select></label>
                    <label class="issues-field" for="report-description">Description<textarea id="report-description" name="description" rows="4" maxlength="1000" placeholder="Explain what is blocked, who is affected, and what you have already tried." required>{{ old('description') }}</textarea></label>
                    @error('project_id')<p class="field-error">{{ $message }}</p>@enderror @error('description')<p class="field-error">{{ $message }}</p>@enderror
                    <div class="report-footer"><p>Use this for blockers that need the professor’s attention.</p><x-button type="submit">Send issue</x-button></div>
                </form>
            </section>
        </div>
        <script type="application/json" data-issues-json>@json($issuePayload)</script>
        <p class="issues-toast" data-issues-toast role="status" aria-live="polite" hidden></p>
    </div>
@endsection

@push('scripts')
    @vite('resources/js/ta-issues.js')
@endpush
