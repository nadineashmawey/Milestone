@extends('layouts.admin')

@section('title', 'Admin Dashboard')
@section('page-class', 'page dashboard')

@push('styles')
    <link rel="stylesheet" href="{{ route('admin.assets.css', ['path' => 'pages/admin-dashboard.css']) }}">
@endpush

@section('content')
<x-admin.page-header eyebrow="System administration" title="University workspace" description="Manage people, academic structure, and retained project records.">
    <a class="btn" href="{{ route('admin.imports') }}">@include('public.partials.icon', ['name' => 'upload', 'size' => 18]) Import users</a>
</x-admin.page-header>

<section class="metrics" aria-label="University overview">
    @foreach ([
        ['Active accounts', $accounts, $deactivated.' deactivated', 'users', ''],
        ['Courses', $courses, $semester ? $semester->offerings_count.' taught in '.$semester->name : 'No active semester', 'folder', 'violet'],
        ['Active projects', $projects, 'Academic and independent', 'grid', 'green'],
        ['Needs review', $queue->sum('count'), $queue->isEmpty() ? 'Nothing is waiting' : 'Listed below', 'bell', 'yellow'],
    ] as [$label, $value, $note, $icon, $tone])
        <article class="card metric">
            <span class="metric-icon {{ $tone }}" aria-hidden="true">@include('public.partials.icon', ['name' => $icon, 'size' => 22])</span>
            <div><p>{{ $label }}</p><strong>{{ $value }}</strong><p>{{ $note }}</p></div>
        </article>
    @endforeach
</section>

<section class="main-grid">
    <article class="card panel">
        <header><h2>Waiting for you</h2><p>Things only an administrator can decide</p></header>
        @if ($queue->isEmpty())
            <p class="queue-empty">Nothing is waiting. New corrections, roster conflicts and reports show up here.</p>
        @else
            <ul class="queue-list">
                @foreach ($queue as $item)
                    <li><a href="{{ $item['href'] }}"><i class="queue-marker"></i><span class="queue-copy"><strong>{{ $item['count'] }} {{ \Illuminate\Support\Str::plural($item['label'], $item['count']) }}</strong><span>{{ $item['hint'] }}</span></span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6" /></svg></a></li>
                @endforeach
            </ul>
        @endif
    </article>
    <article class="card panel">
        @if ($semester)
            <header class="semester-header">
                <div><h2>Current semester</h2><p>{{ $semester->name }} · {{ $semester->starts_on->format('M j') }}–{{ $semester->ends_on->format('M j') }}</p></div>
                <span class="badge success"><i class="dot"></i>Active</span>
            </header>
            <div class="progress-row"><span id="semester-weeks">Teaching weeks</span><strong>{{ $week }} of {{ $weeks }}</strong></div>
            <progress value="{{ $week }}" max="{{ $weeks }}" aria-labelledby="semester-weeks"></progress>
            <dl class="semester-stats">
                <div><dt>Courses</dt><dd>{{ $semester->offerings_count }}</dd></div>
                <div><dt>Enrolled students</dt><dd>{{ $students }}</dd></div>
            </dl>
        @else
            <header><h2>No active semester</h2><p>Add a semester and mark it Active to start teaching in it.</p></header>
        @endif
        <a class="btn secondary" href="{{ route('admin.courses') }}" data-manage-semester>Manage semesters</a>
    </article>
</section>

<section class="card panel">
    <header class="activity-header">
        <div><h2>Recent activity</h2><p>The latest entries in the audit log</p></div>
        <a href="{{ route('admin.audit') }}">View audit log</a>
    </header>
    @if ($activity->isEmpty())
        <p class="queue-empty">Nothing recorded yet.</p>
    @else
        <ul class="activity-list">
            @foreach ($activity as $entry)
                <li><span class="avatar" aria-hidden="true">{{ \Illuminate\Support\Str::of($entry->actor?->name ?? 'System')->explode(' ')->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->join('') }}</span><div><strong>{{ $entry->actor?->name ?? 'System' }}: {{ str($entry->action)->replace(['.', '_'], ' ') }}</strong><time datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->display('M j, g:i A') }}</time></div></li>
            @endforeach
        </ul>
    @endif
</section>
<x-tour />
@endsection
