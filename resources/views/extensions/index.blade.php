@extends('layouts.professor')
@section('title', 'Team Extensions')
@section('content')
<div class="academic-page"><header><p class="ms-muted">Deadline management</p><h1>Team extensions</h1><p>Record an approved email request for one whole team. Other teams keep their deadlines.</p></header>
@include('academic.feedback')
<a class="ms-button ms-button--secondary" href="{{ route('professor.reports.export', 'extensions') }}">Export CSV</a>
@forelse($projects as $project)<x-card><h2>{{ $project->title }}</h2><p>{{ $project->course->label() }}</p>
@foreach($project->teams as $team)<details class="academic-record"><summary>{{ $team->name }} · Record an extension</summary>
@foreach($project->milestones as $milestone)
@php($current = $deadlines->effective($team, $milestone))
<details class="academic-record"><summary>{{ $milestone->name }} · {{ $current->format('M j, Y H:i') }}</summary>
<form class="academic-form" method="POST" action="{{ route('professor.extensions.store') }}">@csrf
<input type="hidden" name="team_id" value="{{ $team->id }}"><input type="hidden" name="milestone_id" value="{{ $milestone->id }}"><input type="hidden" name="expected_due_at" value="{{ $current->toDateTimeString() }}">
<p>Original: {{ $milestone->due_at->format('M j, Y H:i') }}. Current: {{ $current->format('M j, Y H:i') }}.</p>
<label>New deadline<input class="ms-input" type="datetime-local" name="due_at" value="{{ old('due_at') }}" required></label><label>Reason<textarea class="ms-input" name="reason" minlength="10" maxlength="2000" required>{{ old('reason') }}</textarea></label><label>Email reference<input class="ms-input" name="email_reference" maxlength="255" placeholder="Sender, date and subject" value="{{ old('email_reference') }}" required></label>
<label class="academic-check"><input type="checkbox" name="confirmed" value="1" required>I approve this deadline for {{ $team->name }} only.</label><button class="ms-button ms-button--primary">Confirm extension</button></form></details>@endforeach</details>@endforeach
@if($project->teams->isEmpty())<p>No teams have been created for this project.</p>@endif</x-card>
@empty<x-card><p>No active academic projects are available.</p></x-card>@endforelse
<x-card><h2>Deadline history</h2><div class="academic-table-wrap"><table class="academic-table"><thead><tr><th>Team / milestone</th><th>Original</th><th>Previous → new</th><th>Reason / email reference</th><th>Recorded by</th></tr></thead><tbody>
@forelse($history as $change)<tr><td>{{ $change->deadline->team->name }} / {{ $change->deadline->milestone->name }}</td><td>{{ $change->original_due_at->format('M j, Y H:i') }}</td><td>{{ $change->previous_due_at->format('M j, Y H:i') }} → {{ $change->new_due_at->format('M j, Y H:i') }}</td><td>{{ $change->reason }}<br><small>{{ $change->email_reference }}</small></td><td>{{ $change->actor->name }}<br>{{ $change->created_at->format('M j, Y H:i') }}</td></tr>@empty<tr><td colspan="5">No deadline changes have been recorded.</td></tr>@endforelse</tbody></table></div>{{ $history->links() }}</x-card></div>
@endsection
