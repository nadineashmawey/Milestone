@extends('layouts.professor')
@section('title', 'Risk Radar')
@section('content')
<div class="academic-page"><header><p class="ms-muted">Project health</p><h1>Risk Radar</h1><p>Risk of missing the next milestone. Evidence supports a discussion; it never sets a grade.</p></header>
@include('academic.feedback')
<a class="ms-button ms-button--secondary" href="{{ route('professor.reports.export', 'risk') }}">Export CSV</a>
@forelse($projects as $project)<x-card><div class="academic-toolbar"><h2>{{ $project->title }}</h2><form method="POST" action="{{ route('professor.risk-radar.refresh', $project) }}">@csrf<button class="ms-button ms-button--secondary">Refresh estimates</button></form></div>
@forelse($project->teams as $team)
@php($estimate = $estimates->get($team->id))
<details class="academic-record academic-fold" @if($estimate?->level === 'high' || $project->teams->count() === 1) open @endif><summary><h3>{{ $team->name }}</h3>
@if($estimate?->state === 'available')<x-badge :tone="$estimate->level === 'high' ? 'danger' : ($estimate->level === 'medium' ? 'warning' : 'success')">{{ ucfirst($estimate->level) }} risk · {{ round($estimate->probability * 100, 1) }}%</x-badge>@else<x-badge>No estimate</x-badge>@endif</summary>
@if($estimate?->state === 'available')<p>Milestone: {{ $estimate->milestone->name }} · Generated {{ $estimate->updated_at->format('M j, Y H:i') }} · Model {{ $estimate->model_version }}</p><ul>@foreach($estimate->factors as $factor)<li>{{ is_array($factor) ? ($factor['description'] ?? $factor['feature']) : $factor }}</li>@endforeach</ul>
@else<p>{{ $estimate?->state === 'unavailable' ? 'Risk service unavailable. No estimate is shown.' : 'Insufficient data. Record task progress and connect a validated model to calculate risk.' }}</p>@endif
@if($estimate && $estimate->updated_at->lessThan(now()->subMinutes(20)))<p class="ms-muted">This estimate is stale. Refresh before using it.</p>@endif
@if($estimate?->signals)<p>Overdue tasks: {{ $estimate->signals['overdue_tasks'] }} · Blockers: {{ $estimate->signals['unresolved_blockers'] }} · Progress: {{ round($estimate->signals['progress'] * 100) }}% · Days remaining: {{ $estimate->signals['remaining_days'] }} · Task updates in 7 days: {{ $estimate->signals['recent_activity'] }}</p>@endif
<h4>Contribution evidence</h4><div class="academic-table-wrap"><table class="academic-table"><thead><tr><th>Member</th><th>Completed tasks</th><th>Submissions</th><th>Uploads</th><th>Comments</th></tr></thead><tbody>@forelse($team->members as $member)<tr><td>{{ $member->name }}</td>@foreach($evidence[$team->id][$member->id] as $count)<td>{{ $count }}</td>@endforeach</tr>@empty<tr><td colspan="5">No current members.</td></tr>@endforelse</tbody></table></div><p class="ms-muted">Counts are shown separately. They do not measure the quality or share of a member’s work.</p></details>
@empty<p>No teams are available for this project.</p>@endforelse</x-card>
@empty<x-card><p>No active academic projects are available.</p></x-card>@endforelse</div>
@endsection
