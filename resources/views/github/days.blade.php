{{-- Commits under the day they were made, newest first. Needs $commits and $repository. --}}
@foreach ($commits->groupBy(fn ($commit) => $commit->committed_at->display('D, M j, Y')) as $day => $list)
    <h3 class="gh-day">{{ $day }}</h3>
    <ul class="gh-commits">
        @foreach ($list as $commit)
            @php($name = $commit->contributor?->user?->name ?? 'Deleted account')
            <li>
                <span class="gh-avatar" aria-hidden="true">{{ str($name)->explode(' ')->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('') }}</span>
                <div><a href="{{ $repository->url() }}/commit/{{ $commit->sha }}" rel="noopener noreferrer" target="_blank">{{ $commit->message }}</a>
                    <span class="work-meta">{{ $name }} · {{ $commit->committed_at->display('g:i A') }}</span></div>
                <code>{{ substr($commit->sha, 0, 7) }}</code>
            </li>
        @endforeach
    </ul>
@endforeach
