{{-- FR-101: the team's shared GitHub commits made for this milestone. --}}
@php($commits = $github['groups']->get($milestone['id'], collect()))
<details class="ml-versions" @if ($commits->isNotEmpty() && $milestone['state'] === 'active') open @endif>
    <summary>GitHub commits <span class="as-meta">· {{ $commits->count() }}{{ $github['repository']->isStale() ? ' · may be old' : '' }}</span></summary>
    @if ($commits->isEmpty())
        <p class="as-meta">No shared commits for this milestone yet.</p>
    @else
        @include('github.list', ['repository' => $github['repository'], 'limit' => 5, 'class' => 'ml-commits', 'meta' => 'as-meta'])
    @endif
    <p class="ml-commits-more"><a href="{{ route('teams.github', $github['team']) }}#milestone-{{ $milestone['id'] }}">{{ $commits->count() > 5 ? 'See all '.$commits->count().' commits' : 'Open GitHub commits' }}</a></p>
</details>
