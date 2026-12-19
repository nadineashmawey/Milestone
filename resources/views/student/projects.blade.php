@extends('layouts.app')


@section('title', 'My Projects')

@push('styles')
    @vite('resources/css/student-projects.css')
@endpush


@section('page')
    <main id="main" class="projects-page">
        <div class="projects-container">
            <header class="projects-heading">
                <div>
                    <p class="projects-eyebrow">Student workspace</p>
                    <h1>My Projects</h1>
                    <p class="projects-intro">Academic and independent projects share task tools while keeping their rules distinct.</p>
                </div>
                <div class="projects-actions">
                    <a class="ms-button" href="{{ route('projects.join.code') }}">Join with a code</a>
                    <a class="ms-button ms-button--primary projects-create" href="{{ route('student.projects.create') }}"><span aria-hidden="true">＋</span> New independent project</a>
                </div>
            </header>


            @if (session('status'))<x-alert tone="success" :title="session('status')" />@endif
            @error('github')<x-alert tone="error" title="GitHub">{{ $message }}</x-alert>@enderror


            @if ($total)
                <form method="get" action="{{ route('student.projects.index') }}" class="projects-filter" role="search">
                    <label class="sr-only" for="project-search">Search projects</label>
                    <input id="project-search" class="ms-input" type="search" name="q" value="{{ $search }}" placeholder="Search by title or course">
                    <label class="sr-only" for="project-kind">Show</label>
                    <select id="project-kind" class="ms-input" name="kind">
                        @foreach (['' => 'All projects', 'Academic' => 'Academic', 'Independent' => 'Independent', 'Completed' => 'Completed'] as $value => $label)<option value="{{ $value }}" @selected(($kind ?? '') === $value)>{{ $label }}</option>@endforeach
                    </select>
                    <button class="ms-button" type="submit">Filter</button>
                </form>
            @endif

            @if (count($projects))
                <section class="project-grid" aria-label="Your projects">
                    @foreach ($projects as $project)
                        <a class="project-card {{ $loop->first ? 'project-card--featured' : '' }}" href="{{ route('student.projects.show', $project['id']) }}">
                            <div class="project-card__top">
                                <span class="project-folder" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M3.5 6.5A1.5 1.5 0 0 1 5 5h5l2 2h7A1.5 1.5 0 0 1 20.5 8.5v9A1.5 1.5 0 0 1 19 19H5a1.5 1.5 0 0 1-1.5-1.5v-11Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg></span>
                                <span class="project-type {{ $project['kind'] === 'Independent' ? 'project-type--independent' : '' }}"><span></span>{{ $project['kind'] }}</span>
                            </div>
                            <div class="project-card__title">
                                <h2>{{ $project['title'] }}</h2>
                                <p>{{ $project['course'] }}
                                    @if ($project['kind'] === 'Academic')
                                        · {{ $project['professor'] }} · {{ $project['team'] }}
                                    @else
                                        · {{ $project['members'] }} of 10 members · No grading
                                    @endif
                                </p>
                            </div>
                            <div class="project-progress">
                                <div><span>{{ $project['kind'] === 'Academic' ? 'Overall progress' : 'Task progress' }}</span><strong>{{ $project['progress'] }}%</strong></div>
                                <div class="project-progress__track"><span style="width: {{ $project['progress'] }}%"></span></div>
                            </div>
                            <div class="project-card__footer"><span>{{ $project['next'] }}</span><svg viewBox="0 0 20 20" aria-hidden="true"><path d="m7.5 4 6 6-6 6" fill="none" stroke="currentColor" stroke-width="1.8"/></svg></div>
                        </a>
                    @endforeach
                </section>
            @else
                @if ($total)
                <section class="projects-empty"><h2>No matching projects</h2><p><a href="{{ route('student.projects.index') }}">Clear the search</a></p></section>
                @else
                <section class="projects-empty"><span class="project-folder" aria-hidden="true">＋</span><h2>No projects yet</h2>
                    <p>Your professor’s projects appear here when they’re published. You can also start an independent project with friends: no grading, up to 10 members.</p>
                    <p><a class="ms-button ms-button--primary" href="{{ route('student.projects.create') }}">Create an independent project</a></p>
                </section>
                @endif
            @endif
            @if ($past->isNotEmpty())
                <section class="projects-past" aria-labelledby="past-title">
                    <h2 id="past-title">Projects you left</h2>
                    <p>You can still read the work you did.</p>
                    <ul>@foreach ($past as $project)<li><a href="{{ route('student.projects.records', $project->id) }}">{{ $project->title }}</a> {{ $project->course?->label() }}</li>@endforeach</ul>
                </section>
            @endif
        </div>
    </main>
@endsection
