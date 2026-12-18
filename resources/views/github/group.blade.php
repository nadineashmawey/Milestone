{{-- One milestone's commits. Needs $id, $title, $commits, $empty and $repository. --}}
<section class="work-card" id="{{ $id }}" aria-labelledby="{{ $id }}-title">
    <h2 id="{{ $id }}-title">{{ $title }} <span class="work-meta">{{ $commits->count() }} {{ str('commit')->plural($commits->count()) }}</span></h2>
    @if ($commits->isEmpty())
        <p class="work-empty">{{ $empty }}</p>
    @else
        @include('github.list', ['limit' => 50])
        @if ($commits->count() > 50)<p class="work-note" style="margin-top:.8rem">These are the newest 50. <a href="{{ $repository->url() }}/commits" rel="noopener noreferrer" target="_blank">See the rest on GitHub</a>.</p>@endif
    @endif
</section>
