@extends('layouts.app-shell')

@section('title', 'Join with a code')

@push('styles')
    @vite('resources/css/pages/student-team.css')
@endpush

@section('content')
    <div class="as-page st">
        <header class="as-head">
            <div>
                <p class="as-eyebrow">Independent projects</p>
                <h1>Join with a code</h1>
                <p class="as-head-lede">Enter the code the project leader shared with you. You’ll see the project’s name and leader before you ask to join.</p>
            </div>
        </header>
        <section class="as-panel" aria-label="Join code">
            <form method="GET" action="{{ route('projects.join.code') }}" class="as-form">
                <x-input id="st-code" name="code" label="Join code" :value="$code" :error="$error" help="For example CNA-7Q4K." maxlength="40" autocomplete="off" autocapitalize="characters" spellcheck="false" required />
                <div><x-button type="submit">Find the project</x-button></div>
            </form>
            <p class="as-note">Course projects don’t need a code. Your professor adds you, and the project then shows on your dashboard.</p>
        </section>
    </div>
@endsection
