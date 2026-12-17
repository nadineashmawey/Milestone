@extends('layouts.app')
@section('title', 'Academic updates')
@section('content')
<h1>Academic updates</h1>
@include('academic.feedback')
@forelse($updates as $update)
<x-card><p>{{ $update->data['message'] ?? 'Academic update' }}</p><small>{{ $update->created_at->format('M j, Y H:i') }}</small>
@if(!$update->read_at)<form method="POST" action="{{ route('academic.updates.read', $update->id) }}">@csrf<button class="ms-button ms-button--secondary">Mark read</button></form>@endif</x-card>
@empty<x-card><p>No updates yet.</p></x-card>@endforelse
{{ $updates->links() }}
@endsection
