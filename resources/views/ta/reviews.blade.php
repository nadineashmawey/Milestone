@extends('layouts.app')

@section('title', 'TA Reviews')

@section('content')
<div class="ta-reviews" data-review-app>
    <header class="ta-reviews__heading">
        <div>
            <p class="ta-reviews__eyebrow">Teaching assistant workspace</p>
            <h1>Reviews</h1>
            <p class="ta-reviews__intro">Review submissions for projects assigned to you.</p>
        </div>
        <x-badge tone="review">{{ $permission === 'review' ? 'Full review' : ($permission === 'comment' ? 'Comment only' : 'Assigned projects only') }}</x-badge>
    </header>

    @if (session('status'))
        <p class="review-toast" role="status">{{ session('status') }}</p>
    @endif

    <section class="review-workspace" aria-label="Submission review workspace">
        <aside class="review-queue" aria-label="Review queue">
            <form class="review-filters" method="get" action="{{ route('ta.reviews') }}" aria-label="Filter submissions">
                <label>Status
                    <select name="status">
                        <option value="">All statuses</option>
                        @foreach ($statusOptions as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }} ({{ $statusCounts[$value] ?? 0 }})</option>
                        @endforeach
                    </select>
                </label>
                <label>Team
                    <select name="team_id">
                        <option value="">All teams</option>
                        @foreach ($teams as $team)
                            <option value="{{ $team->id }}" @selected((string) request('team_id') === (string) $team->id)>{{ $team->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Milestone
                    <select name="milestone_id">
                        <option value="">All milestones</option>
                        @foreach ($milestones as $milestone)
                            <option value="{{ $milestone->id }}" @selected((string) request('milestone_id') === (string) $milestone->id)>{{ $milestone->name }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit">Filter</button>
            </form>
            <div class="review-queue__heading"><strong>Review queue</strong><span>{{ $submissions->count() }} submissions</span></div>
            <div class="review-submissions" role="list">
                @forelse ($submissions as $submission)
                    @php($latest = $submission->versions->first())
                    <a class="submission-card {{ $selected?->id === $submission->id ? 'is-selected' : '' }}" role="listitem"
                        href="{{ route('ta.reviews', array_merge(request()->query(), ['submission' => $submission->id])) }}"
                        aria-current="{{ $selected?->id === $submission->id ? 'true' : 'false' }}">
                        <strong>{{ $submission->team->name }}</strong>
                        <span>{{ $submission->milestone->name }}</span>
                        <span class="submission-chip submission-chip--info">{{ $submission->statusLabel() }}</span>
                        <small>{{ $latest?->submitted_at?->diffForHumans() ?? 'Submission timestamp unavailable' }}</small>
                    </a>
                @empty
                    <p class="review-empty">No assigned submissions match these filters.</p>
                @endforelse
            </div>
        </aside>

        @if ($selected && $selectedVersion)
            <main class="review-document" aria-label="Selected submission">
                <div class="review-document__title">
                    <div><p class="review-kicker">{{ $selected->milestone->name }}</p><h2>{{ $selected->team->name }}</h2></div>
                    <div class="review-versions" role="group" aria-label="Submission version">
                        @foreach ($selected->versions as $version)
                            <a class="{{ $selectedVersion->id === $version->id ? 'is-active' : '' }}"
                                href="{{ route('ta.reviews', array_merge(request()->query(), ['submission' => $selected->id, 'version' => $version->id])) }}"
                                aria-current="{{ $selectedVersion->id === $version->id ? 'true' : 'false' }}">
                                v{{ $version->number }}{{ $loop->first ? ' Latest' : '' }}
                            </a>
                        @endforeach
                    </div>
                </div>
                <div class="document-preview" aria-label="Submission file list">
                    <article class="paper-preview">
                        <p class="paper-preview__title">{{ $selected->milestone->name }}</p>
                        <p class="paper-preview__subtitle">{{ $selected->team->name }} · Version {{ $selectedVersion->number }}</p>
                        @forelse ($selectedVersion->attachments as $attachment)
                            <p>{{ $attachment->name }} · {{ number_format($attachment->byte_size / 1048576, 2) }} MB</p>
                        @empty
                            <p>No files are attached to this version.</p>
                        @endforelse
                    </article>
                </div>
                <section class="review-detail-section">
                    <h3>Attached files</h3>
                    @forelse ($selectedVersion->attachments as $attachment)
                        <a class="attachment" href="{{ route('ta.reviews.attachments.download', $attachment) }}">
                            <span>File</span>
                            <span><strong>{{ $attachment->name }}</strong><small>{{ strtoupper($attachment->mime_type) }} · {{ number_format($attachment->byte_size / 1048576, 2) }} MB</small></span>
                            <span>Download</span>
                        </a>
                    @empty
                        <p>No files are attached to this version.</p>
                    @endforelse
                </section>
                <section class="review-detail-section activity-section">
                    <h3>Review history</h3>
                    @forelse ($selectedVersion->reviews as $review)
                        <p><small>{{ $review->created_at->format('M j, Y g:i A') }}</small><i></i>{{ $review->reviewer->name }} · {{ ucfirst(str_replace('_', ' ', $review->action)) }}: {{ $review->feedback }}</p>
                    @empty
                        <p>No review has been recorded for this version.</p>
                    @endforelse
                </section>
            </main>
        @else
            <main class="review-document" aria-label="Selected submission">
                <p>Select an assigned submission to review.</p>
            </main>
        @endif

        @if ($selected && $selectedVersion)
            <aside class="review-panel" aria-label="Review feedback">
                <div class="review-score">
                    <div><small>TA permission</small><strong>{{ $permission === 'review' ? 'Full review' : 'Comment only' }}</strong></div>
                    <x-badge>{{ $selected->statusLabel() }}</x-badge>
                </div>
                @if (in_array($selected->status, ['approved', 'graded'], true))
                    <p>This submission is finalized and can no longer be reviewed.</p>
                @else
                    <form method="post" action="{{ route('ta.reviews.store') }}" data-review-form>
                        @csrf
                        <input type="hidden" name="submission_id" value="{{ $selected->id }}">
                        <input type="hidden" name="version_id" value="{{ $selectedVersion->id }}">
                        <input type="hidden" name="revision" value="{{ $selected->revision }}">
                        <label class="feedback-label" for="review-feedback">Review feedback</label>
                        <textarea id="review-feedback" name="feedback" data-feedback rows="5" maxlength="5000" required>{{ old('feedback', $draft?->feedback) }}</textarea>
                        @error('feedback')<p role="alert">{{ $message }}</p>@enderror
                        <div class="review-actions">
                            <button class="review-action review-action--secondary" type="submit" name="action" value="draft">Save draft</button>
                            @if ($permission === 'review')
                                <button class="review-action review-action--danger" type="submit" name="action" value="request">Request resubmission</button>
                            @endif
                            <button class="review-action review-action--primary" type="submit" name="action" value="send">Send review</button>
                        </div>
                    </form>
                @endif
            </aside>
        @endif
    </section>
    <p class="review-toast" role="status" aria-live="polite" data-toast hidden></p>
    <dialog class="review-dialog" data-dialog>
        <form method="dialog"><button class="review-dialog__close" aria-label="Close">×</button></form>
        <span class="review-dialog__icon">↗</span><h2 data-dialog-title>Review sent</h2><p data-dialog-message>Your feedback is ready for the team.</p>
        <button type="button" class="review-action review-action--primary" data-dialog-close>Done</button>
    </dialog>
</div>
@endsection
