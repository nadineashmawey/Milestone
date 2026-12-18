{{-- FR-95: on the "can't open this" pages. Shown to everyone signed in, whatever the address, so it reveals nothing. --}}
@if (request()->hasSession() && auth()->check())
    <form method="POST" action="{{ route('access-requests.store') }}" class="ms-request-access">
        @csrf
        <input type="hidden" name="path" value="{{ \Illuminate\Support\Str::limit(request()->path(), 290, '') }}">
        <label class="ms-field__label" for="access-reason">{{ __('errors.access_label') }}</label>
        <input class="ms-input" id="access-reason" name="reason" maxlength="300">
        <x-button type="submit" variant="secondary">{{ __('errors.access_button') }}</x-button>
    </form>
@endif
