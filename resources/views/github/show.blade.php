{{-- FR-101: a team's shared commits beside each milestone, for the team, its professor and its TA. --}}
@extends('layouts.app')

@section('title', 'GitHub commits · '.$team->name)

@push('styles')
    @vite('resources/css/pages/work.css')
@endpush

@section('page')
<main id="main" class="work-page"><div class="work-container">
    <a class="work-back" href="{{ $back[1] }}">← {{ $back[0] }}</a>
    <header class="work-heading">
        <div><p class="work-eyebrow">{{ $team->project->title }} · {{ $team->name }}</p><h1>GitHub commits</h1>
            <p>Supporting evidence only. Commits never set or change a grade.</p></div>
    </header>

    @if (! $repository)
        <section class="work-card"><h2>No repository connected</h2><p class="work-note">GitHub is optional. The team leader can connect a public repository from the project page.</p></section>
    @else
        <section class="work-card" aria-labelledby="people-title">
            <h2 id="people-title">Who shares their commits</h2>
            <p><a href="{{ $repository->url() }}" rel="noopener noreferrer" target="_blank">{{ $repository->name }}</a> <span class="work-meta">{{ $repository->branchLabel() }} · {{ $repository->readLabel() }}</span></p>
            @if ($repository->isStale())<x-alert tone="info" :title="$repository->staleTitle()">{{ $repository->failure }}</x-alert>@endif
            @include('github.people')
            <p class="work-note" style="margin-top:.8rem">Students choose whether to share. “Confirmed” means they signed in on GitHub; a typed username isn’t proof.@if ($repository->private) This repository is private, so its links only open for people who have access on GitHub.@endif If someone isn’t listed, they haven’t shared. That says nothing about their work. Merge commits aren’t counted.</p>
        </section>

        @foreach ($milestones as $milestone)
            @include('github.group', ['id' => 'milestone-'.$milestone->id, 'title' => $milestone->name, 'commits' => $groups->get($milestone->id, collect()), 'empty' => 'No shared commits for this milestone.'])
        @endforeach
        @if ($groups->has(0) || $milestones->isEmpty())
            @include('github.group', ['id' => 'later', 'title' => $milestones->isEmpty() ? 'All commits' : 'After the last deadline', 'commits' => $groups->get(0, collect()), 'empty' => 'No shared commits yet.'])
        @endif
    @endif
</div></main>
@endsection
