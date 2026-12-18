{{-- FR-101: a team's shared commits beside each milestone, for the team, its professor and its TA. --}}
@extends('layouts.app')

@section('title', 'GitHub commits · '.$team->name)

@push('styles')
    @vite('resources/css/pages/work.css')
@endpush

@section('page')
@php
    $page = route('teams.github', $team->id);
    $sections = $milestones->map(fn ($milestone) => ['id' => 'milestone-'.$milestone->id, 'title' => $milestone->name, 'due' => $deadlines->get($milestone->id), 'commits' => $groups->get($milestone->id, collect())]);
    if ($groups->has(0) || $milestones->isEmpty()) {
        $sections->push(['id' => 'later', 'title' => $milestones->isEmpty() ? 'All commits' : 'After the last deadline', 'due' => null, 'commits' => $groups->get(0, collect())]);
    }
    $most = max(1, (int) $repository?->contributors->max('commits'));
    $busiest = max(1, (int) collect($weeks)->max('count'));
@endphp
<main id="main" class="work-page"><div class="work-container">
    <a class="work-back" href="{{ $back[1] }}">← {{ $back[0] }}</a>
    <header class="work-heading">
        <div><p class="work-eyebrow">{{ $team->project->title }} · {{ $team->name }}</p><h1>GitHub commits</h1>
            @if ($repository)
                <p class="gh-source"><a href="{{ $repository->url() }}" rel="noopener noreferrer" target="_blank">{{ $repository->name }}</a><span>{{ $repository->branchLabel() }}</span><span>{{ $repository->readLabel() }}</span></p>
            @else
                <p>Each commit beside the milestone it was made for.</p>
            @endif</div>
        @if ($repository && $updates)
            <form method="POST" action="{{ route('work.github.refresh', $team->id) }}">@csrf<button class="ms-button ms-button--primary" type="submit">Update now</button></form>
        @endif
    </header>

    @if (session('success'))<x-alert tone="success" :title="session('success')" />@endif

    @if (! $repository)
        <section class="work-card"><h2>No repository connected</h2><p class="work-note">GitHub is optional. The team leader can connect a repository from the project page.</p></section>
    @else
        @if ($repository->isStale())<x-alert tone="info" :title="$repository->staleTitle()">{{ $repository->failure }}</x-alert>@endif

        <dl class="work-numbers">
            <div><dd>{{ $all->count() }}</dd><dt>{{ str('commit')->plural($all->count()) }}{{ $person ? ' by '.($person->user?->name ?? 'a deleted account') : '' }}</dt></div>
            <div><dd>{{ $repository->contributors->count() }}</dd><dt>{{ $repository->contributors->count() === 1 ? 'person shares' : 'people share' }} their commits</dt></div>
            <div><dd>{{ $all->isEmpty() ? '–' : $all->max('committed_at')->display('M j') }}</dd><dt>latest commit</dt></div>
        </dl>

        <div class="gh-layout">
            <div class="gh-main">
                @if ($sections->count() > 1)
                    <nav class="work-tabs work-tabs--plain" aria-label="Milestones">
                        @foreach ($sections as $section)<a href="#{{ $section['id'] }}">{{ $section['title'] }} <b>{{ $section['commits']->count() }}</b></a>@endforeach
                    </nav>
                @endif
                @if ($person)<p class="gh-filter">Showing only {{ $person->user?->name ?? 'a deleted account' }}. <a href="{{ $page }}">Show everyone</a></p>@endif
                @foreach ($sections as $section)
                    @include('github.group', $section + ['empty' => $milestones->isEmpty() ? 'No shared commits yet.' : 'No shared commits for this milestone.'])
                @endforeach
            </div>

            <aside class="gh-side">
                <section class="work-card" aria-labelledby="people-title">
                    <h2 id="people-title">Who shares their commits</h2>
                    <ul class="gh-people">
                        @forelse ($repository->contributors->sortByDesc('commits') as $contributor)
                            @php($name = $contributor->user?->name ?? 'Deleted account')
                            <li>
                                <span class="gh-avatar" aria-hidden="true">{{ str($name)->explode(' ')->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('') }}</span>
                                <div>
                                    @if ($contributor->user_id)<a href="{{ $page }}?student={{ $contributor->user_id }}" @if ($person?->is($contributor)) aria-current="true" @endif>{{ $name }}</a>@else<strong>{{ $name }}</strong>@endif
                                    <span class="work-meta">{{ $contributor->username }} · {{ $contributor->countLabel() }}</span>
                                    <span class="gh-bar" aria-hidden="true"><i style="width: {{ round(100 * (int) $contributor->commits / $most) }}%"></i></span>
                                    <span><x-badge :tone="$contributor->confirmed_at ? 'success' : 'neutral'">{{ $contributor->confirmed_at ? 'confirmed on GitHub' : 'typed, not confirmed' }}</x-badge></span>
                                </div>
                            </li>
                        @empty
                            <li class="work-empty">Nobody has shared their commits yet.</li>
                        @endforelse
                    </ul>
                    @if ($missing->isNotEmpty())<p class="work-note gh-missing">Not sharing: {{ $missing->join(', ', ' and ') }}. Sharing is optional, so this says nothing about their work.</p>@endif
                </section>

                @if ($weeks)
                    <section class="work-card" aria-labelledby="weeks-title">
                        <h2 id="weeks-title">Commits each week</h2>
                        <ol class="gh-weeks">
                            @foreach ($weeks as $week)<li title="Week of {{ $week['start']->format('M j, Y') }}: {{ $week['count'] }}"><span class="ms-sr">Week of {{ $week['start']->format('M j') }}: {{ $week['count'] }}</span><i aria-hidden="true" style="height: {{ $week['count'] ? max(6, round(100 * $week['count'] / $busiest)) : 0 }}%"></i></li>@endforeach
                        </ol>
                        <p class="gh-weeks-ends"><span>{{ $weeks[0]['start']->format('M j') }}</span><span>Busiest: {{ $busiest }}</span><span>{{ end($weeks)['start']->format('M j') }}</span></p>
                    </section>
                @endif

                <section class="work-card" aria-labelledby="about-title">
                    <h2 id="about-title">How to read this</h2>
                    <ul class="gh-notes">
                        <li>Commits are supporting evidence. They never set or change a grade.</li>
                        <li>A commit goes under the first milestone that was still open when it was made.</li>
                        <li>Merge commits aren’t counted.</li>
                        <li>“Confirmed” means the student signed in on GitHub. A typed username isn’t proof.</li>
                        @if ($repository->private)<li>This repository is private, so its links only open for people who have access on GitHub.</li>@endif
                    </ul>
                </section>
            </aside>
        </div>
    @endif
</div></main>
@endsection
