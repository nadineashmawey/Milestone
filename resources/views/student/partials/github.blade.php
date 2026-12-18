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
    @error('branch', 'github')<p class="ms-field__error" role="alert">{{ $message }}</p>@enderror
    @error('repository', 'github')<p class="ms-field__error" role="alert" id="github-error">{{ $message }}</p>@enderror

    @if ($repository)
        <p><a href="{{ $repository->url() }}" rel="noopener noreferrer" target="_blank">{{ $repository->name }}</a>
            <span class="work-meta">{{ $repository->branchLabel() }} · {{ $repository->readLabel() }}</span></p>
        @if ($repository->isStale())<x-alert tone="info" :title="$repository->staleTitle()">{{ $repository->failure }}</x-alert>@endif
        @include('github.people')
        @if ($sharing?->commits === 0)<p class="work-note">GitHub has no commits by {{ $sharing->username }} on this branch. Check the username, and that the email in your Git settings is on your GitHub account.</p>@endif
        <div class="work-actions" style="margin-top:.8rem">
            <a class="ms-button" href="{{ route('teams.github', $team->id) }}">See commits by milestone</a>
            @if ($open)<form method="POST" action="{{ route('work.github.refresh', $team->id) }}">@csrf<button class="ms-button" type="submit">Update now</button></form>@endif
            @if ($open && $sharing)<form method="POST" action="{{ route('work.github.unshare', $team->id) }}">@csrf @method('DELETE')<button class="ms-button" type="submit">Stop sharing my commits</button></form>@endif
        </div>
    @else
        <p class="work-note">Optional. Connect your team’s public repository, then each member decides whether to share their own commits. Your professor and TA see them beside each milestone. They never set a grade.</p>
    @endif

    @if ($open)
        @if ($repository && ! $sharing)
            <form method="POST" action="{{ route('work.github.share', $team->id) }}" class="work-form">@csrf
                <div class="ms-field"><label class="ms-field__label" for="github-username">Your GitHub username</label>
                    <input id="github-username" name="username" class="ms-input" value="{{ old('username') }}" maxlength="39" required autocomplete="off" aria-describedby="github-help"></div>
                <p class="work-note" id="github-help">Milestone reads only this username’s commits in the repository above. You can stop at any time.</p>
                <button class="ms-button" type="submit">Share my commits</button>
            </form>
        @endif
        @if ($leads)
            <details class="work-new" style="margin-top:.8rem" @if(! $repository) open @endif><summary>{{ $repository ? 'Change the repository' : 'Connect a repository' }}</summary>
                <form method="POST" action="{{ route('work.github.connect', $team->id) }}" class="work-form">@csrf
                    <div class="ms-field"><label class="ms-field__label" for="github-repository">Public repository</label>
                        <input id="github-repository" name="repository" class="ms-input" value="{{ old('repository', $repository?->name) }}" placeholder="team-name/project" maxlength="250" required autocomplete="off"></div>
                    <div class="ms-field"><label class="ms-field__label" for="github-branch">Branch (optional)</label>
                        <input id="github-branch" name="branch" class="ms-input" value="{{ old('branch', $repository?->branch) }}" maxlength="100" autocomplete="off" aria-describedby="github-branch-help"></div>
                    <p class="work-note" id="github-branch-help">Leave it empty for the main branch.</p>
                    <button class="ms-button" type="submit">{{ $repository ? 'Change' : 'Connect' }}</button>
                </form>
                @if ($repository)<form method="POST" action="{{ route('work.github.disconnect', $team->id) }}" class="work-form">@csrf @method('DELETE')<button class="ms-button ms-button--danger" type="submit">Disconnect {{ $repository->name }}</button></form>@endif
            </details>
        @endif
    @endif
</section>
@endif
