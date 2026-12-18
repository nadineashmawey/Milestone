@extends('layouts.app-shell')

@section('title', 'Profile')

@push('styles')
    @vite('resources/css/pages/profile.css')
@endpush

@section('content')
    @php
        $p = $profile;
        $v = $p['values'];
        $correctionErrors = $errors->getBag('correction');
        // After a failed save, unticked boxes aren't in the old input, so they must stay unticked.
        $hasOld = session()->hasOldInput();
    @endphp
    <div class="as-page pf">
        @if ($state === 'loading')
            @include('zina.partials.state-loading', ['label' => 'Loading your profile', 'blocks' => 3])
        @elseif ($state === 'error')
            @include('zina.partials.state-error', ['title' => 'We couldn’t load your profile.', 'message' => 'Your settings haven’t changed. This is usually temporary, so try again in a moment.'])
        @else
            <header class="as-head pf-head">
                <div class="pf-identity">
                    @include('zina.partials.avatar', ['name' => $p['display_name'] ?: $p['person']['name'], 'index' => $p['person']['avatar'], 'class' => 'as-avatar--lg'])
                    <div>
                        <p class="as-eyebrow">Account</p>
                        <h1>{{ $p['display_name'] ?: $p['person']['name'] }}</h1>
                        <div class="as-badges pf-badges">
                            <x-badge tone="info">{{ $p['role_label'] }}</x-badge>
                            <span class="as-meta">{{ $p['person']['email'] }}</span>
                        </div>
                    </div>
                </div>
            </header>

            @if ($state === 'empty')
                <x-alert tone="info" title="Welcome to Milestone. Let’s finish your profile.">
                    <p>Check your name and choose how you hear about deadlines and feedback. You can skip this and change it any time.</p>
                    <p><a href="{{ $p['dashboard_href'] }}">Skip for now</a></p>
                </x-alert>
            @endif

            @if (session('profile_saved'))
                <x-alert tone="success" title="Saved">
                    <p>Your profile and notification preferences are up to date.</p>
                </x-alert>
            @endif
            @if ($errors->any())
                <x-alert tone="error" title="We couldn’t save your changes.">
                    <p>Fix {{ $errors->count() === 1 ? 'the highlighted field' : 'the '.$errors->count().' highlighted fields' }} and save again. Nothing else changed.</p>
                </x-alert>
            @endif

            <form method="POST" action="{{ route('profile.update') }}" class="pf-form" data-as-unsaved novalidate>
                @csrf
                @method('PUT')

                <div class="pf-grid">
                    <section class="as-panel" aria-labelledby="pf-personal-title">
                        <div class="as-panel-head"><div><h2 id="pf-personal-title">Personal details</h2><p>Shown to your teams and reviewers.</p></div></div>
                        <div class="pf-fields">
                            <x-input id="pf-first" name="first_name" label="First name" :value="old('first_name', $v['first_name'])" autocomplete="given-name" required />
                            <x-input id="pf-last" name="last_name" label="Last name" :value="old('last_name', $v['last_name'])" autocomplete="family-name" required />
                        </div>

                        <h3 class="pf-subhead">Display preferences</h3>
                        <div class="pf-fields pf-fields--three">
                            <x-select id="pf-date" name="date_format" label="Date format" :options="$options['date_format']" :selected="old('date_format', $v['date_format'])" />
                            <x-select id="pf-time" name="time_format" label="Time format" :options="$options['time_format']" :selected="old('time_format', $v['time_format'])" />
                            <x-select id="pf-week" name="week_start" label="Week starts on" :options="$options['week_start']" :selected="old('week_start', $v['week_start'])" />
                        </div>

                        <h3 class="pf-subhead">Accessibility</h3>
                        <p class="as-meta">Applies to every page once you save.</p>
                        <div class="pf-fields">
                            <x-select id="pf-text-size" name="text_size" label="Text size" :options="$options['text_size']" :selected="(string) old('text_size', $v['text_size'])" />
                        </div>
                        @foreach (['high_contrast' => ['High contrast', 'Stronger borders and text'], 'reduce_motion' => ['Reduce motion', 'Turns off animations']] as $field => [$label, $hint])
                            <label class="pf-switch">
                                <input type="checkbox" name="{{ $field }}" value="1" @checked($hasOld ? filter_var(old($field), FILTER_VALIDATE_BOOLEAN) : $v[$field])>
                                <span><strong>{{ $label }}</strong><small>{{ $hint }}</small></span>
                            </label>
                        @endforeach
                        @if ($p['role'])
                            <p class="pf-tour"><a class="as-text-link" href="{{ $p['tour_href'] }}">Take the welcome tour again @include('public.partials.icon', ['name' => 'arrow', 'size' => 16])</a></p>
                        @endif
                    </section>

                    <section class="as-panel" aria-labelledby="pf-account-title">
                        <div class="as-panel-head"><div><h2 id="pf-account-title">Account details</h2><p>Set by your university. If something is wrong, ask for a correction below.</p></div></div>
                        <dl class="pf-locked">
                            @foreach ($p['locked'] as $field)
                                <div>
                                    <dt>{{ $field['label'] }}</dt>
                                    <dd>
                                        <span class="pf-locked-value">@include('public.partials.icon', ['name' => 'lock', 'size' => 15]){{ $field['value'] }}<span class="as-sr"> (read-only)</span></span>
                                    </dd>
                                </div>
                            @endforeach
                            @foreach ($p['details'] as $detail)
                                <div>
                                    <dt>{{ $detail['label'] }}</dt>
                                    <dd>
                                        @isset($detail['list'])
                                            <ul class="pf-list">@foreach ($detail['list'] as $item)<li>{{ $item }}</li>@endforeach</ul>
                                        @else
                                            @isset($detail['tone'])<x-badge :tone="$detail['tone']">{{ $detail['value'] }}</x-badge>@else<span class="pf-locked-value">{{ $detail['value'] }}</span>@endisset
                                        @endisset
                                        @isset($detail['link'])
                                            <a class="as-text-link" href="{{ $detail['link']['href'] }}">{{ $detail['link']['label'] }}</a>
                                        @endisset
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                </div>

                <section class="as-panel" aria-labelledby="pf-notify-title">
                    <div class="as-panel-head"><div><h2 id="pf-notify-title">Notifications</h2><p>Choose where each kind of update reaches you. {{ in_array(config('mail.default'), ['log', 'array'], true) ? 'Email is simulated; nothing is sent.' : 'Email goes to '.$p['person']['email'].'.' }}</p></div></div>
                    <table class="pf-notify">
                        <caption class="as-sr">Notification channels for each category</caption>
                        <thead><tr><th scope="col">Category</th>@foreach ($channels as $channel => $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($categories as $category => [$label, $description])
                                @php($message = $errors->first('notifications.'.$category))
                                <tr @class(['has-error' => $message])>
                                    <th scope="row">
                                        <strong id="pf-cat-{{ $category }}">{{ $label }}</strong>
                                        <small>{{ $description }}</small>
                                        @if ($message)<small class="ms-field__error" id="pf-cat-{{ $category }}-error">{{ $message }}</small>@endif
                                    </th>
                                    @foreach ($channels as $channel => $channelLabel)
                                        <td data-label="{{ $channelLabel }}">
                                            <label class="pf-toggle">
                                                <input type="checkbox" name="notifications[{{ $category }}][{{ $channel }}]" value="1"
                                                    @checked($hasOld ? filter_var(old('notifications.'.$category.'.'.$channel), FILTER_VALIDATE_BOOLEAN) : $v['notifications'][$category][$channel])
                                                    @if ($message) aria-invalid="true" aria-describedby="pf-cat-{{ $category }}-error" @endif>
                                                <span class="as-sr">{{ $channelLabel }} notifications for {{ $label }}</span>
                                                <span class="pf-toggle-text" aria-hidden="true">{{ $channelLabel }}</span>
                                            </label>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>

                <div class="pf-actions">
                    <p class="as-unsaved" data-as-unsaved-status hidden>@include('public.partials.icon', ['name' => 'alert', 'size' => 16]) You have unsaved changes.</p>
                    @if ($p['saved_at'])<p class="as-note">Last saved today at {{ $p['saved_at'] }}</p>@endif
                    <div class="pf-buttons">
                        <x-button type="reset" variant="secondary">Undo changes</x-button>
                        <x-button type="submit" data-as-busy="Saving…">Save changes</x-button>
                    </div>
                </div>
            </form>

            <section class="as-panel pf-data" aria-labelledby="pf-data-title">
                <div class="as-panel-head"><div><h2 id="pf-data-title" tabindex="-1">Your stored data</h2><p>What Milestone keeps about you. Coursework and grades are kept for a year after a project ends.</p></div></div>
                @if (session('success'))<x-alert tone="success" :title="session('success')" />@endif
                <dl class="pf-stored">
                    @foreach ($p['stored'] as $row)<div><dt>{{ $row['label'] }}</dt><dd>{{ $row['value'] }}</dd></div>@endforeach
                </dl>
                @if ($p['corrections']->isNotEmpty())
                    <h3 class="pf-subhead">Your correction requests</h3>
                    <ul class="pf-corrections">
                        @foreach ($p['corrections'] as $item)
                            <li><span>{{ \App\Models\DataRequest::FIELDS[$item->field] ?? $item->field }} to “{{ $item->requested_value }}”<small>Sent {{ $item->created_at->display('M j, Y') }}</small></span>
                                <x-badge :tone="['open' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$item->status] ?? 'neutral'">{{ ['open' => 'Waiting for the Admin', 'approved' => 'Corrected', 'rejected' => 'Not changed'][$item->status] ?? $item->status }}</x-badge></li>
                        @endforeach
                    </ul>
                @endif
                @auth
                    <details class="pf-correction" @if ($correctionErrors->any()) open @endif>
                        <summary>Request a correction</summary>
                        <form method="POST" action="{{ route('profile.corrections.store') }}">
                            @csrf
                            @if ($correctionErrors->any())<x-alert tone="error" :title="$correctionErrors->first()" />@endif
                            <div class="pf-fields">
                                <x-select id="pf-correct-field" name="field" label="What is wrong?" :options="\App\Models\DataRequest::FIELDS" :selected="old('field', 'name')" />
                                <x-input id="pf-correct-value" name="requested_value" label="What should it say?" :value="old('requested_value')" maxlength="190" required />
                            </div>
                            <x-input id="pf-correct-message" name="message" label="Anything the Admin should know (optional)" :value="old('message')" maxlength="500" />
                            <x-button type="submit" variant="secondary">Send request</x-button>
                        </form>
                    </details>
                @endauth
            </section>
        @endif
    </div>
@endsection
