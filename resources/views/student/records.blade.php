@extends('layouts.app')

@section('title', 'Your records · '.$project->title)

@push('styles')
    @vite('resources/css/pages/work.css')
@endpush

@section('page')
<main id="main" class="work-page"><div class="work-container">
    <a class="work-back" href="{{ $member ? route('student.projects.show', $project->id) : route('student.projects.index') }}">← {{ $member ? $project->title : 'My projects' }}</a>
    <header class="work-heading"><div>
        <p class="work-eyebrow">{{ $project->course?->label() ?? 'Independent project' }}</p>
        <h1>{{ $member ? 'Your contribution' : 'Your records' }}</h1>
        <p>{{ $member
            ? 'What you did on '.$project->title.', each kind on its own. It isn’t a score and it doesn’t set your grade.'
            : 'You’re no longer on '.$project->title.'. You can still read your own work here until its records are deleted.' }}</p>
    </div></header>

    <dl class="work-numbers">
        @foreach (['tasks' => 'Tasks done', 'submissions' => 'Submissions', 'uploads' => 'Files', 'comments' => 'Comments'] as $key => $label)
            <div><dd>{{ $records[$key]->count() }}</dd><dt>{{ $label }}</dt></div>
        @endforeach
    </dl>

    <div class="work-pair">
        <section class="work-card"><h2>Tasks you finished</h2>
            <ul class="work-list">@forelse ($records['tasks'] as $task)<li>{{ $task->title }} <span class="work-meta">{{ $task->completed_at?->display('M j, Y') }}</span></li>@empty<li class="work-empty">None yet.</li>@endforelse</ul>
        </section>
        <section class="work-card"><h2>Work you submitted</h2>
            <ul class="work-list">@forelse ($records['submissions'] as $version)<li>{{ $version->submission->milestone->name }}, version {{ $version->number }} <span class="work-meta">{{ $version->created_at->display('M j, Y · g:i A') }}</span></li>@empty<li class="work-empty">None yet. The team leader submits for the team.</li>@endforelse</ul>
        </section>
        <section class="work-card"><h2>Files you uploaded</h2>
            <ul class="work-list">@forelse ($records['uploads'] as $file)<li>{{ $file->name }} <span class="work-meta">{{ number_format($file->size / 1024) }} KB · {{ $file->created_at->display('M j, Y') }}</span></li>@empty<li class="work-empty">None yet.</li>@endforelse</ul>
        </section>
        <section class="work-card"><h2>Comments you wrote</h2>
            <ul class="work-list">@forelse ($records['comments'] as $comment)<li>{{ \Illuminate\Support\Str::limit($comment->body, 140) }} <span class="work-meta">on “{{ $comment->task->title }}”, {{ $comment->created_at->display('M j, Y') }}</span></li>@empty<li class="work-empty">None yet.</li>@endforelse</ul>
        </section>
    </div>
</div></main>
@endsection
