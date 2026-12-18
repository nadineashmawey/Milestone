// The one Milestone navbar (<x-navbar />). The navbar works without this file; it adds the menus, dropdowns and theme.
const navbars = [...document.querySelectorAll('[data-navbar]')];

navbars.forEach((navbar) => {
    initFit(navbar);
    initMenu(navbar);
    initDropdowns(navbar);
    initRoleSwitch(navbar);
    initProjectSwitch(navbar);
    if (navbar.hasAttribute('data-navbar-guest')) initScrolled(navbar);
});

initGlobalSearch();

function initProjectSwitch(navbar) {
    navbar.querySelectorAll('[data-project-switch]').forEach((select) => {
        select.addEventListener('change', () => {
            if (select.value) window.location.assign(select.value);
        });
    });
}

function initGlobalSearch() {
    const dialog = document.querySelector('[data-global-search]');
    if (!dialog) return;
    const field = dialog.querySelector('[data-global-search-input]');
    const results = dialog.querySelector('[data-global-search-results]');
    const status = dialog.querySelector('[data-global-search-status]');
    let timer;
    let controller;

    const escape = (value) => { const node = document.createElement('span'); node.textContent = value ?? ''; return node.innerHTML; };
    const open = () => {
        if (!dialog.open) dialog.showModal();
        window.setTimeout(() => field.focus(), 0);
    };
    document.querySelectorAll('[data-global-search-open]').forEach((button) => button.addEventListener('click', open));
    document.addEventListener('keydown', (event) => {
        if ((event.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement?.tagName)) || ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k')) {
            event.preventDefault();
            open();
        }
    });
    dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
    dialog.addEventListener('close', () => { controller?.abort(); });

    field.addEventListener('input', () => {
        window.clearTimeout(timer);
        controller?.abort();
        const query = field.value.trim();
        results.replaceChildren();
        if (query.length < 2) { status.textContent = 'Type at least two characters to search.'; return; }
        status.textContent = 'Searching…';
        timer = window.setTimeout(async () => {
            controller = new AbortController();
            try {
                const response = await fetch(`${dialog.dataset.searchUrl}?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' }, signal: controller.signal });
                if (!response.ok) throw new Error();
                const items = (await response.json()).items || [];
                status.textContent = items.length ? `${items.length} result${items.length === 1 ? '' : 's'}` : 'No matching projects, tasks, or people.';
                results.innerHTML = items.map((item) => item.url
                    ? `<a href="${escape(item.url)}" class="ms-global-search__result" role="option"><span class="ms-global-search__type">${escape(item.type)}</span><strong>${escape(item.title)}</strong><small>${escape(item.meta)}</small></a>`
                    : `<div class="ms-global-search__result is-static" role="option" aria-disabled="true"><span class="ms-global-search__type">${escape(item.type)}</span><strong>${escape(item.title)}</strong><small>${escape(item.meta)}</small></div>`).join('');
            } catch (error) {
                if (error.name !== 'AbortError') status.textContent = 'Search could not be loaded. Try again.';
            }
        }, 250);
    });
}
initTheme();
initNotifications();

// Fit the actual links into the available space, retaining the current page in the bar.
function initFit(navbar) {
    const nav = navbar.querySelector('.ms-navbar__nav');
    const list = nav?.querySelector('.ms-navbar__list');
    const more = nav?.querySelector('.ms-navbar__more');
    if (!list || !more) return;
    const button = more.querySelector('button');
    const panel = more.querySelector('ul');
    const entries = [...list.children];
    const close = (focus = false) => {
        panel.hidden = true;
        button.setAttribute('aria-expanded', 'false');
        if (focus) button.focus();
    };
    const fit = () => {
        close();
        entries.forEach(entry => { entry.hidden = false; });
        more.hidden = true;
        panel.replaceChildren();
        navbar.classList.remove('is-tight', 'is-compact');
        const width = () => [...list.children].filter(item => !item.hidden).reduce((sum, item) => sum + item.getBoundingClientRect().width, 0)
            + Math.max(0, entries.filter(item => !item.hidden).length - 1) * 2
            + (more.hidden ? 0 : more.getBoundingClientRect().width + 2);
        if (width() <= nav.clientWidth) return;
        // Tighter spacing first, then each name under its icon, so every item still says what it is. The rest go in More.
        for (const step of ['is-tight', 'is-compact']) {
            navbar.classList.add(step);
            if (width() <= nav.clientWidth) return;
        }
        more.hidden = false;
        const candidates = entries.filter(entry => !entry.querySelector('[aria-current="page"]')).reverse();
        for (const entry of candidates) {
            if (width() <= nav.clientWidth) break;
            entry.hidden = true;
        }
        const overflow = entries.filter(entry => entry.hidden);
        if (!overflow.length) { more.hidden = true; return; }
        overflow.forEach(entry => {
            const copy = entry.cloneNode(true);
            copy.hidden = false;
            panel.append(copy);
        });
        button.classList.toggle('is-active', Boolean(panel.querySelector('[aria-current="page"]')));
    };
    button.addEventListener('click', () => {
        if (!panel.hidden) { close(); return; }
        navbar.querySelectorAll('[data-navbar-dropdown-toggle][aria-expanded="true"]').forEach(toggle => toggle.click());
        panel.hidden = false;
        button.setAttribute('aria-expanded', 'true');
    });
    more.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !panel.hidden) { event.preventDefault(); close(true); return; }
        if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        if (panel.hidden) button.click();
        const links = [...panel.querySelectorAll('a[href]')];
        if (!links.length) return;
        const index = links.indexOf(document.activeElement);
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? links.length - 1
            : event.key === 'ArrowDown' ? (index + 1) % links.length : (index <= 0 ? links.length - 1 : index - 1);
        links[next].focus();
    });
    more.addEventListener('focusout', event => { if (event.relatedTarget && !more.contains(event.relatedTarget)) close(); });
    document.addEventListener('click', event => { if (!more.contains(event.target)) close(); });
    fit();
    let previousWidth = nav.clientWidth;
    new ResizeObserver(() => {
        if (nav.clientWidth !== previousWidth) { previousWidth = nav.clientWidth; fit(); }
    }).observe(nav);
    document.fonts?.ready.then(fit);
    window.addEventListener('load', fit);
}

// Mobile menu: opens the full item list, closes on Escape or a link click, and returns focus to the button.
function initMenu(navbar) {
    const toggle = navbar.querySelector('[data-navbar-menu-toggle]');
    const menu = toggle && document.getElementById(toggle.getAttribute('aria-controls'));
    if (!toggle || !menu) return;

    const setOpen = (open, { focus = false } = {}) => {
        toggle.setAttribute('aria-expanded', String(open));
        menu.hidden = !open;
        if (!open && focus) toggle.focus();
    };

    toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
    menu.addEventListener('click', (event) => {
        if (event.target.closest('a[href]')) setOpen(false);
    });
    navbar.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') setOpen(false, { focus: true });
    });
    // Matches the breakpoints in navbar.css, where the menu button disappears.
    window.matchMedia(navbar.hasAttribute('data-navbar-guest') ? '(min-width: 901px)' : '(min-width: 1081px)').addEventListener('change', (event) => {
        if (event.matches) setOpen(false);
    });
}

// Notifications and account dropdowns: one open at a time, Escape returns focus, a click outside closes.
function initDropdowns(navbar) {
    const dropdowns = [...navbar.querySelectorAll('[data-navbar-dropdown]')].map((root) => ({
        root,
        toggle: root.querySelector('[data-navbar-dropdown-toggle]'),
        panel: root.querySelector('[data-navbar-dropdown-panel]'),
    })).filter((dropdown) => dropdown.toggle && dropdown.panel);

    const setOpen = (dropdown, open, { focus = false } = {}) => {
        dropdown.toggle.setAttribute('aria-expanded', String(open));
        dropdown.panel.hidden = !open;
        if (open) dropdown.root.dispatchEvent(new CustomEvent('navbar:open', { bubbles: true }));
        if (!open && focus) dropdown.toggle.focus();
    };

    dropdowns.forEach((dropdown) => {
        dropdown.toggle.addEventListener('click', () => {
            const open = dropdown.toggle.getAttribute('aria-expanded') !== 'true';
            dropdowns.forEach((other) => other !== dropdown && setOpen(other, false));
            setOpen(dropdown, open);
        });
        dropdown.root.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !dropdown.panel.hidden) {
                event.stopPropagation();
                setOpen(dropdown, false, { focus: true });
            }
        });
        dropdown.root.addEventListener('focusout', (event) => {
            if (!dropdown.root.contains(event.relatedTarget) && event.relatedTarget) setOpen(dropdown, false);
        });
    });

    document.addEventListener('click', (event) => {
        dropdowns.forEach((dropdown) => {
            if (!dropdown.root.contains(event.target)) setOpen(dropdown, false);
        });
    });
}

// Dev-only role switcher (local environment): switching submits right away.
function initRoleSwitch(navbar) {
    navbar.querySelectorAll('[data-navbar-role-switch] select').forEach((select) => {
        select.addEventListener('change', () => select.form.submit());
    });
}

function initScrolled(navbar) {
    const update = () => navbar.classList.toggle('is-scrolled', window.scrollY > 8);
    update();
    window.addEventListener('scroll', update, { passive: true });
}

// Dark mode. partials/theme-init.blade.php has already set the mode before the first paint; this keeps the toggles,
// <html class="dark" data-theme> and localStorage in step. With no saved choice, the system setting is followed live.
function initTheme() {
    const root = document.documentElement;
    const buttons = [...document.querySelectorAll('[data-navbar-theme]')];
    const media = window.matchMedia?.('(prefers-color-scheme: dark)');
    const saved = () => { try { return localStorage.getItem('milestone-theme'); } catch { return null; } };
    const apply = (dark) => {
        root.classList.toggle('dark', dark);
        root.dataset.theme = dark ? 'dark' : 'light';
        buttons.forEach((button) => {
            button.setAttribute('aria-pressed', String(dark));
            button.title = dark ? 'Dark mode is on' : 'Dark mode is off';
        });
    };

    buttons.forEach((button) => button.addEventListener('click', () => {
        const dark = root.dataset.theme !== 'dark';
        try { localStorage.setItem('milestone-theme', dark ? 'dark' : 'light'); } catch { /* Private mode: the choice lasts for this page only. */ }
        apply(dark);
    }));
    media?.addEventListener?.('change', (event) => { if (!saved()) apply(event.matches); });
    apply(root.dataset.theme === 'dark');
}

// The bell: the latest notifications, from the server. While the page is open it asks for new ones every minute (FR-103).
function initNotifications() {
    const toggle = document.querySelector('[data-notifications-toggle]');
    const popover = document.querySelector('[data-notifications-popover]');
    const preview = document.querySelector('[data-notification-preview]');
    if (!toggle || !popover || !preview) return;

    let state = { unread: 0, items: [] };
    try { state = JSON.parse(toggle.dataset.notifications); } catch { /* Nothing to show. */ }
    const base = popover.querySelector('[data-notifications-view-all]')?.href;

    const render = () => {
        toggle.setAttribute('aria-label', state.unread ? `Notifications, ${state.unread} unread` : 'Notifications');
        toggle.classList.toggle('has-unread', state.unread > 0);
        preview.replaceChildren();
        state.items.forEach((item) => {
            const link = document.createElement(base ? 'a' : 'div');
            link.className = `ms-notification-preview__item${item.unread ? '' : ' is-read'}`;
            if (base) link.href = `${base}?notification=${encodeURIComponent(item.id)}`;
            link.innerHTML = '<span class="ms-notification-preview__dot" aria-hidden="true"></span><span><strong></strong><small></small></span>';
            link.querySelector('strong').textContent = item.title;
            link.querySelector('small').textContent = item.time;
            preview.append(link);
        });
        if (!state.items.length) preview.innerHTML = '<p class="ms-notification-preview__empty">You’re all caught up.</p>';
    };

    const refresh = async () => {
        if (!toggle.dataset.notificationsFeed || document.hidden) return;
        try {
            const response = await fetch(toggle.dataset.notificationsFeed, { headers: { Accept: 'application/json' } });
            if (response.ok) { state = await response.json(); render(); }
        } catch { /* Offline: keep what is shown and try again in a minute. */ }
    };

    render();
    popover.closest('[data-navbar-dropdown]')?.addEventListener('navbar:open', refresh);
    window.addEventListener('notifications-state-change', refresh);
    window.setInterval(refresh, 60000);
}
