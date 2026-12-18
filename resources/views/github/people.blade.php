{{-- Who opted in, and how many commits each has. Needs $repository. --}}
<ul class="work-list">
    @forelse ($repository->contributors as $person)
        <li>{{ $person->user?->name ?? 'Deleted account' }} <span class="work-meta">{{ $person->username }} ({{ $person->confirmed_at ? 'confirmed on GitHub' : 'typed, not confirmed' }}) · {{ $person->countLabel() }}@if ($person->last_commit_at) · last one {{ $person->last_commit_at->display('M j, Y') }}@endif</span></li>
    @empty
        <li class="work-empty">Nobody has shared their commits yet.</li>
    @endforelse
</ul>
