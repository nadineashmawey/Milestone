@extends('layouts.app-shell')

@section('title', 'Join '.$preview['title'])

@push('styles')
    @vite('resources/css/pages/student-team.css')
@endpush

@section('content')
    {{-- FR-46: someone with the code sees only the project name, its leader and its size until they're approved. --}}
    @php($invitation = $preview['invitation'])
    <div class="as-page st">
        <header class="as-head">
            <div>
                <p class="as-eyebrow">Independent project · Join code {{ $preview['code'] }}</p>
                <h1>{{ $preview['title'] }}</h1>
                <p class="as-head-lede">{{ $preview['member_count'] }} of {{ $preview['capacity'] }} members@if ($preview['leader']) · {{ $preview['leader'] }} leads this project@endif</p>
                <div class="as-badges st-head-badges">
                    @include('zina.partials.project-type', ['type' => 'Independent'])
                    <x-badge>No professor or grading</x-badge>
                </div>
            </div>
        </header>

        @if (session('join_status'))
            <x-alert tone="success" title="Done"><p>{{ session('join_status') }}</p></x-alert>
        @endif
        @if ($errors->any())
            <x-alert tone="error" title="That didn’t go through.">@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach</x-alert>
        @endif

        <section class="as-panel" aria-labelledby="st-join-preview-title">
            @if ($preview['is_member'])
                <h2 id="st-join-preview-title">You’re already a member.</h2>
                <p><x-button :href="route('student.team.show', $preview['project']->id)">Go to the team</x-button></p>
            @elseif ($preview['is_finished'])
                <h2 id="st-join-preview-title">This project is finished.</h2>
                <p>Nobody new can join. Ask {{ $preview['leader'] ?? 'the leader' }} if you think this is a mistake.</p>
            @elseif ($invitation)
                <h2 id="st-join-preview-title">You’re invited to join.</h2>
                <p>The invitation expires {{ $invitation->expires_at->format('M j') }}. Once you accept, you see the project’s tasks, files and history.</p>
                <div class="st-request-actions">
                    <form method="POST" action="{{ route('projects.join.decline', [$preview['code'], $invitation->id]) }}">
                        @csrf
                        <x-button type="submit" variant="secondary">Decline</x-button>
                    </form>
                    <form method="POST" action="{{ route('projects.join.accept', [$preview['code'], $invitation->id]) }}">
                        @csrf
                        <x-button type="submit">Accept and join</x-button>
                    </form>
                </div>
            @elseif ($preview['pending_request'])
                <h2 id="st-join-preview-title">Your request is waiting.</h2>
                <p>{{ $preview['leader'] ?? 'The leader' }} can approve or decline it. You’ll see the project once you’re approved.</p>
            @else
                <h2 id="st-join-preview-title">Ask to join</h2>
                <p>{{ $preview['leader'] ?? 'The leader' }} sees your name and message, and decides.</p>
                <form method="POST" action="{{ route('projects.join.request', $preview['code']) }}" class="as-form">
                    @csrf
                    <x-textarea id="st-join-message" name="message" label="Message (optional)" rows="3" :value="old('message')" help="Up to 500 characters." />
                    <div><x-button type="submit">Send join request</x-button></div>
                </form>
            @endif
        </section>
    </div>
@endsection
