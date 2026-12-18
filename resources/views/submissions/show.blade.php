@extends('layouts.professor')
@section('title', 'Review submission')
@section('content')
@php
 $project = $submission->team->project;
 $latest = $submission->versions->first();
 $draft = $submission->reviews->where('reviewer_id', auth()->id())->where('submission_version_id', $latest?->id)->sortByDesc('id')->first();
 $maximum = round($project->total_grade * $submission->milestone->weight / 100, 1);
 $due = app(\App\Services\DeadlineService::class)->effective($submission->team, $submission->milestone);
 $ta = $ta ?? false;
@endphp
<div class="academic-page">
<header><a href="{{ $ta ? route('ta.reviews') : route('professor.submissions.index') }}">← Review queue</a><h1>{{ $submission->team->name }} · {{ $submission->milestone->name }}</h1><p>{{ $project->title }} · {{ $submission->status }}</p></header>
@include('academic.feedback')
<div class="academic-grid">
<section class="ms-stack"><x-card><h2>Files and version history</h2>
@foreach($submission->versions as $version)
<article class="academic-record"><h3>Version {{ $version->number }} <small>{{ $version->created_at->format('M j, Y H:i') }}</small>@if($due && $version->created_at->greaterThan($due)) <x-badge tone="warning">Late</x-badge>@endif</h3><p>{{ $version->note }}</p>
@foreach($version->attachments as $file)<p><a href="{{ route('academic.files.show', $file) }}">{{ $file->name }}</a> · {{ number_format($file->size / 1024, 1) }} KB</p>@endforeach
@foreach($version->links ?? [] as $link)<p><a href="{{ $link }}" rel="noopener noreferrer" target="_blank">{{ $link }}</a></p>@endforeach
</article>@endforeach
@if(\App\Models\GithubRepository::where('team_id', $submission->team_id)->exists())<p><a href="{{ route('teams.github', $submission->team_id) }}#milestone-{{ $submission->milestone_id }}">GitHub commits for this milestone</a></p>@endif</x-card>
<x-card><h2>Review history</h2>@forelse($submission->reviews->sortByDesc('id') as $review)<article class="academic-record"><strong>{{ $review->reviewer->name }} · {{ ucfirst($review->action) }}</strong><small> {{ $review->created_at->format('M j, Y H:i') }} · version {{ $review->version->number }}</small><p>{{ $review->feedback }}</p>@if($review->grade !== null)<p>Grade: {{ $review->grade }} / {{ $maximum }}</p>@endif</article>@empty<p>No reviews yet.</p>@endforelse</x-card></section>
@if($ta)
<x-card><h2>TA review</h2>
@if($submission->finalized_at)<p class="academic-notice">The professor released the grade. This submission is locked.</p>
@else
<form class="academic-form" method="POST" action="{{ route('ta.submissions.review', $submission) }}">@csrf
<input type="hidden" name="revision" value="{{ $submission->revision }}"><input type="hidden" name="version_id" value="{{ $latest->id }}">
<p>Reviewing version {{ $latest->number }}. TAs write feedback; only the professor grades and decides.</p>
<label>Feedback<textarea class="ms-input" name="feedback" rows="6" maxlength="5000">{{ old('feedback', $draft?->feedback) }}</textarea></label>
<label>Decision<select class="ms-input" name="action"><option value="draft">Save draft</option><option value="comment">Post feedback</option>@if($fullReview ?? false)<option value="reviewed">Mark TA reviewed</option>@endif</select></label>
<button class="ms-button ms-button--primary">Save review</button>
</form>@endif</x-card></div></div>
@else
<x-card><h2>Professor review</h2>
@if($submission->finalized_at)<p class="academic-notice">Final grade: {{ $submission->grade }} / {{ $maximum }}. Released {{ $submission->finalized_at->format('M j, Y H:i') }}. This grade is locked.</p>
@else
<form class="academic-form" method="POST" action="{{ route('professor.submissions.review', $submission) }}">@csrf
<input type="hidden" name="revision" value="{{ $submission->revision }}"><input type="hidden" name="version_id" value="{{ $latest->id }}">
<p>Reviewing version {{ $latest->number }}. Milestone maximum: {{ $maximum }} points.</p>
@forelse($project->criteria as $criterion)
<label>{{ $criterion->name }} / {{ $criterion->max_points }}<input class="ms-input" type="number" name="scores[{{ $criterion->id }}]" min="0" max="{{ $criterion->max_points }}" step="0.1" value="{{ old('scores.'.$criterion->id, $draft?->scores[$criterion->id] ?? '') }}"></label>
@empty<label>Team grade<input class="ms-input" type="number" name="grade" min="0" max="{{ $maximum }}" step="0.1" value="{{ old('grade', $draft?->grade) }}"></label>@endforelse
@if($project->criteria->isNotEmpty())<p class="ms-muted">Rubric scores are scaled to this milestone’s {{ $submission->milestone->weight }}% weight.</p>@endif
<label>Feedback<textarea class="ms-input" name="feedback" rows="6" maxlength="5000">{{ old('feedback', $draft?->feedback) }}</textarea></label>
<details><summary>Individual adjustments (optional)</summary><p>Enter an amount and an evidence-based reason. Adjusted grades must stay within 0–{{ $maximum }}.</p>
@foreach($submission->team->members as $member)<fieldset><legend>{{ $member->name }}</legend><label>Adjustment<input class="ms-input" type="number" step="0.1" name="adjustments[{{ $member->id }}][amount]" value="{{ old('adjustments.'.$member->id.'.amount') }}"></label><label>Evidence reason<input class="ms-input" name="adjustments[{{ $member->id }}][reason]" maxlength="2000" value="{{ old('adjustments.'.$member->id.'.reason') }}"></label></fieldset>@endforeach</details>
<label>Decision<select class="ms-input" name="action"><option value="draft">Save draft</option><option value="comment">Post feedback</option><option value="resubmit">Request resubmission</option><option value="approve">Approve</option><option value="finalize">Release and finalize grade</option></select></label>
<label class="academic-check"><input type="checkbox" name="confirmed" value="1"> I confirm the selected decision. Finalizing releases the grade and locks further edits.</label>
<button class="ms-button ms-button--primary">Save review</button>
</form>@endif</x-card></div></div>
@endif
@endsection
