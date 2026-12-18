{{-- One milestone's commits by day. Needs $id, $title, $due, $commits, $empty and $repository. --}}
@php($shown = 10)
<section class="work-card gh-group" id="{{ $id }}" aria-labelledby="{{ $id }}-title">
    <header>
        <h2 id="{{ $id }}-title">{{ $title }}</h2>
        <span class="work-meta">@if ($due)Due {{ $due->display('M j, Y') }} · @endif{{ $commits->count() }} {{ str('commit')->plural($commits->count()) }}</span>
    </header>
    @if ($commits->isEmpty())
        <p class="work-empty">{{ $empty }}</p>
    @else
        @include('github.days', ['commits' => $commits->take($shown)])
        @if ($commits->count() > $shown)
            <details class="gh-more"><summary>Show {{ min(50, $commits->count()) - $shown }} more</summary>
                @include('github.days', ['commits' => $commits->slice($shown, 50 - $shown)])
            </details>
        @endif
        @if ($commits->count() > 50)<p class="work-note gh-rest">These are the newest 50. <a href="{{ $repository->url() }}/commits/{{ $repository->branch }}" rel="noopener noreferrer" target="_blank">See the rest on GitHub</a>.</p>@endif
    @endif
</section>
