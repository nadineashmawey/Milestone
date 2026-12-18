{{-- FR-101: the team leader picks one of the repositories GitHub says both they and Milestone can read. --}}
@extends('layouts.app')

@section('title', 'Choose a repository · '.$team->name)

@push('styles')
    @vite('resources/css/pages/work.css')
@endpush

@section('page')
<main id="main" class="work-page"><div class="work-container">
    <a class="work-back" href="{{ route('student.projects.show', $team->project_id) }}#github">← {{ $team->project->title }}</a>
    <header class="work-heading">
        <div><p class="work-eyebrow">{{ $team->project->title }} · {{ $team->name }}</p><h1>Choose a repository</h1>
            <p>Milestone can only read, and only the repositories you let it read on GitHub.</p></div>
    </header>

    @if ($repositories)
        <section class="work-card" aria-labelledby="choose-title">
            <h2 id="choose-title">Repositories Milestone can read</h2>
            <form method="POST" action="{{ route('work.github.pick', $team->id) }}" class="work-form">@csrf
                <fieldset class="github-choices" @error('repository') aria-describedby="choose-error" @enderror>
                    <legend class="ms-sr">Repository</legend>
                    @foreach ($repositories as $repository)
                        <label class="work-check"><input type="radio" name="repository" value="{{ $repository['name'] }}" required @checked(old('repository', count($repositories) === 1 ? $repository['name'] : null) === $repository['name'])>
                            <span>{{ $repository['name'] }} <span class="work-meta">{{ $repository['private'] ? 'Private' : 'Public' }}@if ($repository['branch']) · main branch is {{ $repository['branch'] }}@endif</span></span></label>
                    @endforeach
                </fieldset>
                @error('repository')<p class="ms-field__error" role="alert" id="choose-error">{{ $message }}</p>@enderror
                <x-input id="choose-branch" name="branch" label="Branch (optional)" help="Leave it empty for the main branch." :value="old('branch')" maxlength="100" autocomplete="off" />
                <p class="work-note">Your teammates, professor and TA will see the commit titles of members who share, even if the repository is private.</p>
                <button class="ms-button ms-button--primary" type="submit">Connect this repository</button>
            </form>
        </section>
    @endif

    <section class="work-card" aria-labelledby="missing-title">
        <h2 id="missing-title">{{ $repositories ? 'Don’t see your repository?' : 'Milestone can’t read any of your repositories yet' }}</h2>
        <p class="work-note">Its owner has to let Milestone read it on GitHub: press the button, choose <strong>Only select repositories</strong>, and pick your project. If a teammate owns it, send them this page’s button link, then connect again once they’re done.</p>
        <p style="margin-top:.8rem"><a class="ms-button {{ $repositories ? '' : 'ms-button--primary' }}" href="{{ $accessUrl }}">Give Milestone access on GitHub</a></p>
        <p class="work-meta" style="margin-top:.6rem; overflow-wrap:anywhere">{{ $accessUrl }}</p>
    </section>
</div></main>
@endsection
