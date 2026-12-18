{{--
    The one Milestone navbar. See docs/navbar.md.
      <x-navbar />                         signed-in bar for the current role (layouts/app includes it; pages never do)
      <x-navbar variant="guest" />         public header for Home and Help ( :full="false" gives Help's short bar)
    Preview only (the /ui-kit page): role="professor" forces a role, preview stops it sticking to the top.
--}}
@props(['variant' => 'app', 'full' => true, 'role' => null, 'preview' => false])
@php
    use App\Support\DashboardRoute;
    use App\Support\Navigation;

    $id = 'ms-navbar'.($preview ? '-preview-'.($role ?? $variant) : '');
    $links = Navigation::accountLinks();
@endphp

{{-- The saved theme is applied before the page paints by partials/theme-init (in layouts/base). --}}

@if ($variant === 'guest')
    <header {{ $attributes->class(['ms-navbar', 'ms-navbar--guest', 'is-preview' => $preview]) }} data-navbar data-navbar-guest>
        <div class="ms-navbar__inner">
            <a class="ms-navbar__brand" href="{{ route('home') }}">
                <x-logo alt="Milestone home" />
            </a>

            @if ($full)
                <nav class="ms-navbar__nav ms-navbar__nav--guest" aria-label="Main">
                    @foreach (config('milestone_home.nav') as $link)
                        <a class="ms-navbar__link" href="{{ $link['href'] }}">{{ $link['label'] }}</a>
                    @endforeach
                    <a class="ms-navbar__link" href="{{ route('help') }}" @if (request()->routeIs('help')) aria-current="page" @endif>Help</a>
                </nav>
            @endif

            <div @class(['ms-navbar__actions', 'is-short' => ! $full])>
                <button type="button" class="ms-navbar__icon" data-navbar-theme aria-pressed="false" title="Dark mode">
                    <span class="ms-navbar__theme-dark">@include('public.partials.icon', ['name' => 'moon', 'size' => 18])</span>
                    <span class="ms-navbar__theme-light">@include('public.partials.icon', ['name' => 'sun', 'size' => 18])</span>
                    <span class="ms-sr">Dark mode</span>
                </button>
                @unless ($full)
                    <x-button variant="ghost" :href="route('home')">@include('public.partials.icon', ['name' => 'back', 'size' => 18]) Home</x-button>
                @endunless
                @auth
                    @if ($links['logout'])
                        <form method="POST" action="{{ $links['logout'] }}" class="ms-navbar__form ms-navbar__wide">
                            @csrf
                            <x-button type="submit" variant="ghost">Sign out</x-button>
                        </form>
                    @endif
                    <x-button :href="$links['dashboard']" @class(['ms-navbar__wide' => $full])>Go to dashboard</x-button>
                @else
                    @if ($full)
                        <x-button variant="ghost" :href="$links['login']" class="ms-navbar__wide">Sign in</x-button>
                        <x-button :href="$links['register']" class="ms-navbar__wide">Get started</x-button>
                    @else
                        <x-button :href="$links['login']">Sign in</x-button>
                    @endif
                @endauth
                @if ($full)
                    <button type="button" class="ms-navbar__menu-button" aria-expanded="false" aria-controls="{{ $id }}-menu" data-navbar-menu-toggle>
                        @include('public.partials.icon', ['name' => 'menu', 'size' => 20])<span class="ms-sr">Menu</span>
                    </button>
                @endif
            </div>
        </div>

        @if ($full)
            {{-- Without JavaScript the menu button can't open, so show the links in the bar instead. --}}
            <noscript><style>@media (max-width: 900px) { .ms-navbar--guest .ms-navbar__inner { flex-wrap: wrap; padding-block: 12px; } .ms-navbar--guest .ms-navbar__nav--guest { display: flex; order: 3; width: 100%; overflow-x: auto; } .ms-navbar--guest .ms-navbar__menu-button { display: none; } }</style></noscript>
            <div class="ms-navbar__panel" id="{{ $id }}-menu" hidden data-navbar-menu>
                <nav aria-label="Mobile">
                    @foreach (config('milestone_home.nav') as $link)
                        <a class="ms-navbar__panel-link" href="{{ $link['href'] }}">{{ $link['label'] }}</a>
                    @endforeach
                    <a class="ms-navbar__panel-link" href="{{ route('help') }}">Help</a>
                </nav>
                <div class="ms-navbar__panel-actions">
                    @auth
                        <x-button :href="$links['dashboard']">Go to dashboard</x-button>
                        @if ($links['logout'])
                            <form method="POST" action="{{ $links['logout'] }}" class="ms-navbar__form">
                                @csrf
                                <x-button type="submit" variant="secondary">Sign out</x-button>
                            </form>
                        @endif
                    @else
                        <x-button variant="secondary" :href="$links['login']">Sign in</x-button>
                        <x-button :href="$links['register']">Create account</x-button>
                    @endauth
                </div>
            </div>
        @endif
    </header>
@else
    @php
        $role = in_array($role, Navigation::ROLES, true) ? $role : Navigation::role();
        $roleLabel = Navigation::roleLabel($role);
        $items = Navigation::items($role);
        $person = Navigation::person($role);
        $homeHref = Navigation::href(DashboardRoute::forRole($role));
        $notificationsHref = Navigation::href('notifications');
        $profileHref = Navigation::href('profile.edit');
        $switchable = ! $preview && Navigation::canSwitchRole();
        $navLabel = ($roleLabel === 'TA' ? 'TA' : $roleLabel).' navigation'.($preview ? ' (preview)' : '');
        // A project-list page already is the switcher; repeating every title there would also pollute its search results.
        $onProjectIndex = request()->routeIs('student.projects.index', 'professor.projects.index', 'admin.projects');
        $projectOptions = ! $preview && ! $onProjectIndex ? Navigation::projectOptions($role) : [];
        $courseOptions = ! $preview ? Navigation::courseOptions($role) : [];
    @endphp
    <header {{ $attributes->class(['ms-navbar', 'ms-navbar--app', 'is-preview' => $preview]) }} data-navbar data-navbar-role="{{ $role }}">
        <div class="ms-navbar__inner">
            <a class="ms-navbar__brand" href="{{ $homeHref === '#' ? route('home') : $homeHref }}">
                <x-logo :alt="'Milestone, '.$roleLabel.' dashboard'" />
            </a>

            <nav class="ms-navbar__nav" aria-label="{{ $navLabel }}">
                <ul class="ms-navbar__list">
                    @foreach ($items as $item)
                        <li>@include('partials.navbar-item', ['item' => $item, 'class' => 'ms-navbar__link'])</li>
                    @endforeach
                </ul>
                <div class="ms-navbar__more" hidden>
                    <button type="button" class="ms-navbar__more-button" aria-expanded="false" aria-controls="{{ $id }}-more">More</button>
                    <ul class="ms-navbar__more-list" id="{{ $id }}-more" hidden></ul>
                </div>
            </nav>

            <div class="ms-navbar__actions">
                <span class="ms-navbar__role ms-navbar__wide">{{ $roleLabel }}</span>

                @if ($courseOptions)
                    <label class="ms-navbar__project-switch ms-navbar__course-switch">
                        <span class="ms-sr">Select course</span>
                        <select data-project-switch title="Select course">
                            <option value="">Courses</option>
                            @foreach ($courseOptions as $courseOption)
                                <option value="{{ $courseOption['url'] }}" @selected($courseOption['url'] === request()->fullUrl())>{{ $courseOption['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif

                @if (count($projectOptions) > 1)
                    <label class="ms-navbar__project-switch ms-navbar__wide">
                        <span class="ms-sr">Switch project</span>
                        <select data-project-switch title="Switch project">
                            <option value="">Switch project…</option>
                            @foreach ($projectOptions as $projectOption)
                                <option value="{{ $projectOption['url'] }}" @selected($projectOption['url'] === request()->fullUrl())>{{ $projectOption['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif

                @if ($switchable)
                    <form method="POST" action="{{ route('prototype.context') }}" class="ms-navbar__form ms-navbar__switch ms-navbar__wide" data-navbar-role-switch>
                        @csrf
                        <input type="hidden" name="redirect" value="{{ request()->getRequestUri() }}">
                        <label for="{{ $id }}-role" class="ms-sr">Preview the navbar as</label>
                        <select id="{{ $id }}-role" name="role" title="Dev only: preview each role’s navbar">
                            @foreach (Navigation::ROLES as $option)
                                <option value="{{ $option }}" @selected($option === $role)>View as {{ Navigation::roleLabel($option) }}</option>
                            @endforeach
                        </select>
                        <noscript><button type="submit" class="ms-button ms-button--small">Switch</button></noscript>
                    </form>
                @endif

                @auth
                    <button type="button" class="ms-navbar__icon ms-navbar__wide" data-global-search-open title="Search projects, tasks, and people" aria-haspopup="dialog">
                        @include('public.partials.icon', ['name' => 'search', 'size' => 19])<span class="ms-sr">Search</span>
                    </button>
                @endauth

                <button type="button" class="ms-navbar__icon ms-navbar__wide" data-navbar-theme aria-pressed="false" title="Dark mode">
                    <span class="ms-navbar__theme-dark">@include('public.partials.icon', ['name' => 'moon', 'size' => 18])</span>
                    <span class="ms-navbar__theme-light">@include('public.partials.icon', ['name' => 'sun', 'size' => 18])</span>
                    <span class="ms-sr">Dark mode</span>
                </button>

                <a class="ms-navbar__icon ms-navbar__wide" href="{{ route('help') }}" title="Help">
                    @include('public.partials.icon', ['name' => 'help', 'size' => 19])<span class="ms-sr">Help</span>
                </a>

                {{-- The latest notifications. The full list is Raghad's page (shared/notifications). --}}
                <div class="ms-navbar__dropdown ms-notification-menu" data-navbar-dropdown>
                    @php
                        $feed = app(\App\Services\NotificationFeed::class);
                        $bell = ['unread' => $feed->unread(auth()->user()), 'items' => $feed->items(auth()->user(), 3)];
                    @endphp
                    <button type="button" class="ms-navbar__icon ms-navbar__bell{{ $bell['unread'] ? ' has-unread' : '' }}" aria-expanded="false" aria-controls="{{ $id }}-notifications"
                        data-navbar-dropdown-toggle data-notifications-toggle data-notifications='@json($bell, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT)' @auth data-notifications-feed="{{ route('notifications.feed') }}" @endauth aria-label="{{ $bell['unread'] ? 'Notifications, '.$bell['unread'].' unread' : 'Notifications' }}" title="Notifications">
                        @include('public.partials.icon', ['name' => 'bell', 'size' => 19])
                        <span class="ms-navbar__dot" aria-hidden="true"></span>
                    </button>
                    <section class="ms-navbar__popover ms-notifications-popover" id="{{ $id }}-notifications" hidden data-navbar-dropdown-panel data-notifications-popover aria-label="Notifications">
                        <header>
                            <strong>Notifications</strong>
                            @if ($notificationsHref !== '#')
                                <a href="{{ $notificationsHref }}" data-notifications-view-all>View all</a>
                            @else
                                <span aria-disabled="true" title="Coming soon">View all</span>
                            @endif
                        </header>
                        <div data-notification-preview><p class="ms-notification-preview__empty">Open the bell to load your latest updates.</p></div>
                    </section>
                </div>

                <div class="ms-navbar__dropdown" data-navbar-dropdown>
                    <button type="button" class="ms-navbar__avatar-button" aria-expanded="false" aria-controls="{{ $id }}-account" data-navbar-dropdown-toggle title="Your account">
                        <span class="ms-navbar__avatar ms-navbar__avatar--{{ $person['avatar'] % 5 }}" aria-hidden="true">{{ $person['initials'] }}</span>
                        <span class="ms-sr">Account menu for {{ $person['name'] }}</span>
                    </button>
                    <div class="ms-navbar__popover ms-navbar__account" id="{{ $id }}-account" hidden data-navbar-dropdown-panel>
                        <p class="ms-navbar__account-name"><strong>{{ $person['name'] }}</strong><small>{{ $person['detail'] }}</small></p>
                        @foreach (['Course' => $courseOptions, 'Project' => count($projectOptions) > 1 ? $projectOptions : []] as $pickerLabel => $pickerOptions)
                            @if ($pickerOptions)
                                <label class="ms-navbar__mobile-project">
                                    <span>{{ $pickerLabel }}</span>
                                    <select data-project-switch>
                                        <option value="">Choose a {{ strtolower($pickerLabel) }}</option>
                                        @foreach ($pickerOptions as $pickerOption)
                                            <option value="{{ $pickerOption['url'] }}">{{ $pickerOption['label'] }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                        @endforeach
                        <ul>
                            <li>
                                @if ($profileHref !== '#')
                                    <a href="{{ $profileHref }}" @if (request()->routeIs('profile.*')) aria-current="page" @endif>@include('public.partials.icon', ['name' => 'user', 'size' => 17]) Profile</a>
                                @else
                                    <span aria-disabled="true" title="Coming soon">@include('public.partials.icon', ['name' => 'user', 'size' => 17]) Profile</span>
                                @endif
                            </li>
                            @if ($person['signed_in'] && $links['logout'])
                                <li>
                                    <form method="POST" action="{{ $links['logout'] }}" class="ms-navbar__form">
                                        @csrf
                                        <button type="submit">@include('public.partials.icon', ['name' => 'logout', 'size' => 17]) Sign out</button>
                                    </form>
                                </li>
                            @elseif (! $person['signed_in'])
                                <li><a href="{{ $links['login'] }}">@include('public.partials.icon', ['name' => 'logout', 'size' => 17]) Sign in</a></li>
                            @endif
                        </ul>
                    </div>
                </div>

                <button type="button" class="ms-navbar__menu-button" aria-expanded="false" aria-controls="{{ $id }}-menu" data-navbar-menu-toggle>
                    @include('public.partials.icon', ['name' => 'menu', 'size' => 20])<span class="ms-sr">Menu</span>
                </button>
            </div>
        </div>

        {{-- Phones and small tablets: the full list with labels. --}}
        <div class="ms-navbar__panel" id="{{ $id }}-menu" hidden data-navbar-menu>
            <ul class="ms-navbar__panel-list" aria-label="{{ $navLabel }}">
                @foreach ($items as $item)
                    <li>@include('partials.navbar-item', ['item' => $item, 'class' => 'ms-navbar__panel-link'])</li>
                @endforeach
            </ul>
            <div class="ms-navbar__panel-tools">
                <span class="ms-navbar__role">{{ $roleLabel }}</span>
                @auth
                    <button type="button" class="ms-navbar__tool" data-global-search-open>@include('public.partials.icon', ['name' => 'search', 'size' => 18]) Search</button>
                @endauth
                @if (count($projectOptions) > 1)
                    <label class="ms-navbar__mobile-project">
                        <span>Project</span>
                        <select data-project-switch>
                            <option value="">Choose a project</option>
                            @foreach ($projectOptions as $projectOption)
                                <option value="{{ $projectOption['url'] }}">{{ $projectOption['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if ($switchable)
                    <form method="POST" action="{{ route('prototype.context') }}" class="ms-navbar__form ms-navbar__switch" data-navbar-role-switch>
                        @csrf
                        <input type="hidden" name="redirect" value="{{ request()->getRequestUri() }}">
                        <label for="{{ $id }}-role-mobile" class="ms-sr">Preview the navbar as</label>
                        <select id="{{ $id }}-role-mobile" name="role">
                            @foreach (Navigation::ROLES as $option)
                                <option value="{{ $option }}" @selected($option === $role)>View as {{ Navigation::roleLabel($option) }}</option>
                            @endforeach
                        </select>
                        <noscript><button type="submit" class="ms-button ms-button--small">Switch</button></noscript>
                    </form>
                @endif
                <button type="button" class="ms-navbar__tool" data-navbar-theme aria-pressed="false">
                    <span class="ms-navbar__theme-dark">@include('public.partials.icon', ['name' => 'moon', 'size' => 18])</span>
                    <span class="ms-navbar__theme-light">@include('public.partials.icon', ['name' => 'sun', 'size' => 18])</span>
                    Dark mode
                </button>
                <a class="ms-navbar__tool" href="{{ route('help') }}">@include('public.partials.icon', ['name' => 'help', 'size' => 18]) Help</a>
            </div>
        </div>

        @auth
            <dialog class="ms-global-search" data-global-search data-search-url="{{ route('global-search') }}" aria-labelledby="{{ $id }}-search-title">
                <form method="dialog" class="ms-global-search__head">
                    <div>
                        <strong id="{{ $id }}-search-title">Search Milestone</strong>
                        <small>Projects, tasks, and people you can access</small>
                    </div>
                    <button class="ms-navbar__icon" value="cancel" aria-label="Close search">@include('public.partials.icon', ['name' => 'x', 'size' => 19])</button>
                </form>
                <label class="ms-global-search__field">
                    @include('public.partials.icon', ['name' => 'search', 'size' => 20])
                    <span class="ms-sr">Search projects, tasks, and people</span>
                    <input type="search" autocomplete="off" maxlength="80" placeholder="Search projects, tasks, and people…" data-global-search-input>
                    <kbd>Esc</kbd>
                </label>
                <p class="ms-global-search__status" data-global-search-status>Type at least two characters to search.</p>
                <div class="ms-global-search__results" data-global-search-results role="listbox" aria-label="Search results"></div>
            </dialog>
        @endauth
    </header>
@endif
