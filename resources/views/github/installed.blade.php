{{-- Back from GitHub after changing what Milestone may read. --}}
@extends('layouts.app')

@section('title', 'GitHub access saved')

@push('styles')
    @vite('resources/css/pages/work.css')
@endpush

@section('page')
<main id="main" class="work-page"><div class="work-container">
    <header class="work-heading"><div><p class="work-eyebrow">{{ $team->project->title }} · {{ $team->name }}</p><h1>GitHub saved your choice</h1><p>One step left: pick the repository for this project.</p></div></header>
    <section class="work-card">
        <form method="POST" action="{{ route('work.github.signin', [$team->id, 'connect']) }}">@csrf<button class="ms-button ms-button--primary" type="submit">Choose the repository</button></form>
    </section>
</div></main>
@endsection
