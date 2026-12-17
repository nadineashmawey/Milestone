{{-- "Your next step": the one thing to do first, at the top of both dashboards. Nothing shows when there isn't one. --}}
@if ($step)
    <section class="as-next" aria-labelledby="as-next-title">
        <span class="as-next-icon" aria-hidden="true">@include('public.partials.icon', ['name' => 'arrow', 'size' => 20])</span>
        <div class="as-next-body">
            <p class="as-next-eyebrow">Your next step</p>
            <h2 id="as-next-title">{{ $step['title'] }}</h2>
            <p>{{ $step['detail'] }}</p>
        </div>
        <a class="as-next-cta" href="{{ $step['href'] }}" @if ($step['href'] === '#') aria-disabled="true" @endif>{{ $step['cta'] }}<span class="as-sr">: {{ $step['title'] }}</span></a>
    </section>
@endif
