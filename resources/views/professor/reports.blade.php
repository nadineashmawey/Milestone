@extends('layouts.app')

@section('title', $title.' · Reports')

@push('styles')
    @vite('resources/css/pages/work.css')
@endpush

@section('page')
<main id="main" class="work-page"><div class="work-container">
    <header class="work-heading">
        <div><p class="work-eyebrow">Reports</p><h1>{{ $title }}</h1><p>{{ $about }}</p></div>
        <div class="work-actions">
            <a class="ms-button ms-button--primary" href="{{ route('professor.reports.export', [$report] + $filters) }}">Download CSV</a>
            <a class="ms-button" href="{{ route('professor.reports.pdf', [$report] + $filters) }}">Download PDF</a>
        </div>
    </header>

    <nav class="work-tabs" aria-label="Reports">
        @foreach (\App\Services\ClassReports::REPORTS as $key => [$label])
            <a href="{{ route('professor.reports.index', ['report' => $key] + $filters) }}" @if($key === $report) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <form method="get" action="{{ route('professor.reports.index') }}" class="work-card work-form-row">
        <input type="hidden" name="report" value="{{ $report }}">
        <div class="ms-field"><label class="ms-field__label" for="r-project">Project</label>
            <select id="r-project" name="project" class="ms-input"><option value="">All projects</option>@foreach ($projects as $project)<option value="{{ $project->id }}" @selected(($filters['project'] ?? null) == $project->id)>{{ $project->title }}</option>@endforeach</select></div>
        <div class="ms-field"><label class="ms-field__label" for="r-team">Team</label>
            <select id="r-team" name="team" class="ms-input"><option value="">All teams</option>@foreach ($projects as $project)<optgroup label="{{ $project->title }}">@foreach ($project->teams as $team)<option value="{{ $team->id }}" @selected(($filters['team'] ?? null) == $team->id)>{{ $team->name }}</option>@endforeach</optgroup>@endforeach</select></div>
        @unless (in_array($report, ['progress', 'contributions'], true))
            <div class="ms-field"><label class="ms-field__label" for="r-milestone">Milestone</label>
                <select id="r-milestone" name="milestone" class="ms-input"><option value="">All milestones</option>@foreach ($projects as $project)<optgroup label="{{ $project->title }}">@foreach ($project->milestones as $milestone)<option value="{{ $milestone->id }}" @selected(($filters['milestone'] ?? null) == $milestone->id)>{{ $milestone->name }}</option>@endforeach</optgroup>@endforeach</select></div>
        @endunless
        <div class="work-actions"><button class="ms-button" type="submit">Show</button>@if ($filters)<a class="ms-button ms-button--ghost" href="{{ route('professor.reports.index', ['report' => $report]) }}">Clear</a>@endif</div>
    </form>

    @if ($rows->isEmpty())
        <section class="work-card"><h2>Nothing to show</h2><p class="work-note">{{ $filters ? 'No records match these filters. Clear them to see everything.' : 'This report fills in as your teams work.' }}</p></section>
    @else
        <section class="work-card">
            <p class="work-note" id="r-count">{{ $rows->count() > $shown->count() ? 'The first '.$shown->count().' of '.$rows->count().' rows. Download the report for all of them.' : $rows->count().' '.str('row')->plural($rows->count()) }}</p>
            <div class="work-table" tabindex="0" role="region" aria-label="{{ $title }}"><table aria-describedby="r-count">
                <thead><tr>@foreach ($headings as $heading)<th scope="col">{{ $heading }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($shown as $row)<tr>@foreach ($row as $cell)<td>{{ $cell ?? '–' }}</td>@endforeach</tr>@endforeach</tbody>
            </table></div>
        </section>
    @endif
    <p class="work-note">The PDF prints Western letters only, so use the CSV if names are in Arabic.</p>
</div></main>
@endsection
