{{-- Commits, newest first. Needs $commits and $repository; shows $limit of them. --}}
<ul class="{{ $class ?? 'work-list' }}">
    @foreach ($commits->take($limit) as $commit)
        <li><a href="{{ $repository->url() }}/commit/{{ $commit->sha }}" rel="noopener noreferrer" target="_blank">{{ $commit->message }}</a>
            <span class="{{ $meta ?? 'work-meta' }}">{{ $commit->contributor?->user?->name ?? 'Deleted account' }} · {{ $commit->committed_at->display('M j, Y · g:i A') }}</span></li>
    @endforeach
</ul>
