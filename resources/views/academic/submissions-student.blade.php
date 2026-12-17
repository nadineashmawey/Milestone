@extends('layouts.app')
@section('title', 'Milestone submissions')
@section('content')
<div class="academic-page"><h1>Milestone submissions</h1><p>Team leaders submit academic work. Each successful submission creates a new version.</p>
@include('academic.feedback')
@forelse($teams as $team)<x-card><h2>{{ $team->project->title }} · {{ $team->name }}</h2>
@foreach($team->project->milestones as $milestone)
<details class="academic-record"><summary>{{ $milestone->name }} · due {{ $deadlines->effective($team, $milestone)->format('M j, Y H:i') }}</summary>
@if($team->leader_id === auth()->id())
<form class="academic-form" method="POST" enctype="multipart/form-data" action="{{ route('student.milestone-submissions.store') }}">@csrf
<input type="hidden" name="team_id" value="{{ $team->id }}"><input type="hidden" name="milestone_id" value="{{ $milestone->id }}">
<label>Files (up to 25 MB each)<input class="ms-input" type="file" name="files[]" multiple accept=".pdf,.docx,.xlsx,.pptx,.txt,.csv,.png,.jpg,.jpeg,.zip"></label>
<label>Deliverable link (optional)<input class="ms-input" type="url" name="links[]" placeholder="https://"></label>
<label>Note<textarea class="ms-input" name="note" maxlength="2000"></textarea></label><button class="ms-button ms-button--primary">Submit new version</button></form>
@else<p>Your team leader submits this milestone.</p>@endif
@foreach($submissions->where('team_id', $team->id)->where('milestone_id', $milestone->id) as $submission)
<p>Status: {{ $submission->status }} @if($submission->finalized_at) · Team grade: {{ $submission->grade }} @endif</p>
@foreach($submission->versions as $version)<h3>Version {{ $version->number }}</h3><small>{{ $version->created_at->format('M j, Y H:i') }}</small>@foreach($version->attachments as $file)<p><a href="{{ route('academic.files.show', $file) }}">{{ $file->name }}</a></p>@endforeach @endforeach
@foreach($submission->reviews as $review)<article class="academic-record"><strong>{{ $review->reviewer->name }} · {{ $review->action }}</strong><p>{{ $review->feedback }}</p>
@if($review->action === 'finalize' && isset($review->adjustments[auth()->id()]))<p>Your grade: {{ number_format($submission->grade + $review->adjustments[auth()->id()]['amount'], 1) }} (adjustment {{ $review->adjustments[auth()->id()]['amount'] }}). {{ $review->adjustments[auth()->id()]['reason'] }}</p>@endif</article>@endforeach
@endforeach</details>@endforeach</x-card>
@empty<x-card><p>You have no active academic teams yet.</p></x-card>@endforelse</div>
@endsection
