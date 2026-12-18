@extends('layouts.admin')

@section('title', 'System')

@push('styles')
    <link rel="stylesheet" href="{{ route('admin.assets.css', ['path' => 'pages/admin-support.css']) }}">
@endpush

@section('content')
<x-admin.page-header eyebrow="Admin · Operations" title="System" description="Whether everything is running, what went wrong lately, and the problems people reported." />

<section class="card support-block" aria-labelledby="health-title">
    <h2 id="health-title">Health</h2>
    <ul class="system-checks">
        @foreach ($checks as $check)
            <li>
                <div><strong>{{ $check['label'] }}</strong><span>{{ $check['value'] }}</span>@if ($check['help'])<small>{{ $check['help'] }}</small>@endif</div>
                <x-badge :tone="$check['ok'] ? 'success' : 'warning'">{{ $check['ok'] ? 'Working' : 'Needs attention' }}</x-badge>
            </li>
        @endforeach
    </ul>
</section>

@php($github = app(\App\Services\GithubApp::class)->configured())
<section class="card support-block" aria-labelledby="github-title">
    <h2 id="github-title">Private GitHub repositories</h2>
    @error('github')<p class="ms-field__error" role="alert">{{ $message }}</p>@enderror
    @if ($github)
        <p>Set up. Team leaders can connect private repositories.</p>
    @else
        <p>Not set up. Teams can connect public repositories only.</p>
        @if (app()->isLocal())<p><a class="btn" href="{{ route('admin.github') }}">Set up</a></p>@else<p>docs/operations.md has the steps.</p>@endif
    @endif
</section>

<section class="card support-block" aria-labelledby="reports">
    <h2 id="reports">Problem reports</h2>
    @forelse ($reports as $report)
        <article class="support-team">
            <h3>{{ $report->reference }}: {{ config('milestone_home.report_categories.'.$report->category, str($report->category)->replace('_', ' ')->ucfirst()) }}</h3>
            <p>{{ $report->description }}</p>
            <small>{{ $report->name }}, <a href="mailto:{{ $report->email }}">{{ $report->email }}</a>, {{ $report->created_at->display('M j, Y · g:i A') }}</small>
            <form method="POST" action="{{ route('admin.system.reports.update', $report) }}" class="system-status">@csrf @method('PATCH')
                <label for="report-{{ $report->id }}">Status</label>
                <select class="ms-input" id="report-{{ $report->id }}" name="status">@foreach ($statuses as $value => $label)<option value="{{ $value }}" @selected($report->status === $value)>{{ $label }}</option>@endforeach</select>
                <button class="btn" type="submit">Save<span class="ms-sr"> the status of {{ $report->reference }}</span></button>
            </form>
        </article>
    @empty
        <p>Nobody has reported a problem.</p>
    @endforelse
    {{ $reports->links() }}
</section>

<section class="card support-block" aria-labelledby="errors-title">
    <h2 id="errors-title">Recent errors</h2>
    @if ($recentErrors === [])
        <p>No errors in the last three log files.</p>
    @else
        <ul class="system-errors">
            @foreach ($recentErrors as $entry)<li><small>{{ $entry['at'] }} · {{ $entry['level'] }}</small><span>{{ $entry['message'] }}</span></li>@endforeach
        </ul>
    @endif
</section>
@endsection
