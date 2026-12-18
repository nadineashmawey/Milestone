{{-- FR-101: optional GitHub evidence on a student's project page. Needs $team. --}}
@php
    $repository = \App\Models\GithubRepository::with('contributors.user:id,name')->where('team_id', $team->id)->first();
    $sharing = $repository?->contributors->firstWhere('user_id', auth()->id());
    $leads = $team->leader_id === auth()->id();
    $open = ! $team->project->isFinished();
@endphp
@if ($repository || ($leads && $open))
<section class="work-card" id="github" aria-labelledby="github-title">
    <h2 id="github-title">GitHub commits</h2>
    @error('username', 'github')<p class="ms-field__error" role="alert" id="github-error">{{ $message }}</p>@enderror
    @error('repository', 'github')<p class="ms-field__error" role="alert" id="github-error">{{ $message }}</p>@enderror

    @if ($repository)
        <p><a href="https://github.com/{{ $repository->name }}" rel="noopener noreferrer" target="_blank">{{ $repository->name }}</a>
            <span class="work-meta">{{ $repository->synced_at ? 'Updated '.$repository->synced_at->diffForHumans() : 'Not read yet' }}</span></p>
        @if ($repository->isStale())<x-alert tone="info" title="These numbers may be old">{{ $repository->failure }}</x-alert>@endif
        <ul class="work-list">
            @forelse ($repository->contributors as $person)
                <li>{{ $person->user?->name }} <span class="work-meta">{{ $person->username }} · {{ $person->commits === null ? 'waiting for GitHub' : $person->commits.' '.str('commit')->plural($person->commits) }}</span></li>
            @empty
                <li class="work-empty">Nobody has shared their commits yet.</li>
            @endforelse
        </ul>
    @else
        <p class="work-note">Optional. Connect your team’s public repository, then each member decides whether to share their own commits. Your professor sees the counts next to your other work. They never set a grade.</p>
    @endif

    @if ($open)
        @if ($sharing)
            <form method="POST" action="{{ route('work.github.unshare', $team->id) }}">@csrf @method('DELETE')<button class="ms-button" type="submit">Stop sharing my commits</button></form>
        @elseif ($repository)
            <form method="POST" action="{{ route('work.github.share', $team->id) }}" class="work-form">@csrf
                <div class="ms-field"><label class="ms-field__label" for="github-username">Your GitHub username</label>
                    <input id="github-username" name="username" class="ms-input" value="{{ old('username') }}" maxlength="39" required autocomplete="off" aria-describedby="github-help"></div>
                <p class="work-note" id="github-help">Milestone counts this username’s commits in the repository above. You can stop at any time.</p>
                <button class="ms-button" type="submit">Share my commits</button>
            </form>
        @endif
        @if ($leads)
            <details class="work-new" @if(! $repository) open @endif><summary>{{ $repository ? 'Change the repository' : 'Connect a repository' }}</summary>
                <form method="POST" action="{{ route('work.github.connect', $team->id) }}" class="work-form">@csrf
                    <div class="ms-field"><label class="ms-field__label" for="github-repository">Public repository</label>
                        <input id="github-repository" name="repository" class="ms-input" value="{{ old('repository', $repository?->name) }}" placeholder="team-name/project" maxlength="200" required autocomplete="off"></div>
                    <button class="ms-button" type="submit">{{ $repository ? 'Change' : 'Connect' }}</button>
                </form>
                @if ($repository)<form method="POST" action="{{ route('work.github.disconnect', $team->id) }}" class="work-form">@csrf @method('DELETE')<button class="ms-button ms-button--danger" type="submit">Disconnect {{ $repository->name }}</button></form>@endif
            </details>
        @endif
    @endif
</section>
@endif
