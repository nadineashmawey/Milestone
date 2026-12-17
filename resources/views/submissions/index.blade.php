@extends('layouts.professor')
@section('title', 'Submissions and reviews')
@section('content')
<div class="academic-page"><header class="academic-toolbar"><div><p class="ms-muted">Academic assessment</p><h1>Submissions & reviews</h1><p>Review team work, preserve versions and release finalized grades.</p></div><a class="ms-button ms-button--secondary" href="{{ route('academic.updates') }}">Academic updates</a></header>
@include('academic.feedback')
<a class="ms-button ms-button--secondary" href="{{ route('professor.reports.export', 'submissions') }}">Export CSV</a>
<x-card><form class="academic-filters" method="GET"><label>Status<select class="ms-input" name="status"><option value="">All statuses</option>@foreach(['Submitted','TA reviewed','Needs resubmission','Approved','Graded'] as $status)<option @selected(request('status') === $status)>{{ $status }}</option>@endforeach</select></label>
<label>Team<select class="ms-input" name="team"><option value="">All teams</option>@foreach($projects as $project)<optgroup label="{{ $project->title }}">@foreach($project->teams as $team)<option value="{{ $team->id }}" @selected(request('team') == $team->id)>{{ $team->name }}</option>@endforeach</optgroup>@endforeach</select></label>
<label>Milestone<select class="ms-input" name="milestone"><option value="">All milestones</option>@foreach($projects as $project)<optgroup label="{{ $project->title }}">@foreach($project->milestones as $milestone)<option value="{{ $milestone->id }}" @selected(request('milestone') == $milestone->id)>{{ $milestone->name }}</option>@endforeach</optgroup>@endforeach</select></label><button class="ms-button ms-button--primary">Filter</button><a href="{{ route('professor.submissions.index') }}">Clear</a></form></x-card>
<x-card><div class="academic-table-wrap"><table class="academic-table"><thead><tr><th>Team / project</th><th>Milestone</th><th>Deadline</th><th>Status</th><th>Review</th></tr></thead><tbody>
@forelse($submissions as $submission)<tr><td>{{ $submission->team->name }}<br><small>{{ $submission->team->project->title }}</small></td><td>{{ $submission->milestone->name }}</td><td>{{ app(\App\Services\DeadlineService::class)->effective($submission->team, $submission->milestone)->format('M j, Y H:i') }}</td><td><x-badge>{{ $submission->status }}</x-badge></td><td><a href="{{ route('professor.submissions.show', $submission) }}">Open review</a></td></tr>
@empty<tr><td colspan="5">No submissions match these filters. Submitted work will appear here.</td></tr>@endforelse
</tbody></table></div>{{ $submissions->links() }}</x-card></div>
@endsection
