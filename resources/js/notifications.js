const app = document.querySelector('[data-notifications-app]');

if (app) {
    let notifications = JSON.parse(app.querySelector('[data-notification-json]')?.textContent || '[]');
    const list = app.querySelector('[data-notification-list]');
    const detail = app.querySelector('[data-notification-detail]');
    const filters = [...app.querySelectorAll('[data-filter]')];
    const tabs = [...app.querySelectorAll('[data-channel]')];
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let activeFilter = 'all'; let activeChannel = 'in-app'; let active = null; let timer;
    const icons = {
        calendar: '<svg viewBox="0 0 24 24"><rect x="4" y="6" width="16" height="14" rx="2"/><path d="M8 3v5m8-5v5M4 10h16"/></svg>',
        folder: '<svg viewBox="0 0 24 24"><path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/></svg>',
        comment: '<svg viewBox="0 0 24 24"><path d="M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H9l-5 3V7a2 2 0 0 1 1-2Z"/><path d="M8 10h8m-8 4h5"/></svg>',
        users: '<svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 20v-1a6 6 0 0 1 12 0v1ZM16 5a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 5v1h-3"/></svg>',
        chart: '<svg viewBox="0 0 24 24"><path d="M4 19V5m0 14h16M7 15l4-4 3 2 5-6"/></svg>',
        shield: '<svg viewBox="0 0 24 24"><path d="M12 3 20 6v5c0 5-3.4 8.2-8 10-4.6-1.8-8-5-8-10V6Z"/></svg>',
        bell: '<svg viewBox="0 0 24 24"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>',
    };
    const esc = (value) => { const node = document.createElement('span'); node.textContent = value ?? ''; return node.innerHTML; };
    const rowFor = (id) => notifications.find((item) => item.id === id);
    const toast = (text) => { const node = app.querySelector('[data-notification-toast]'); node.textContent = text; node.hidden = false; clearTimeout(timer); timer = setTimeout(() => { node.hidden = true; }, 2500); };
    async function send(url, method = 'POST') {
        const response = await fetch(url, { method, headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } });
        if (!response.ok) throw new Error('The update could not be saved. Refresh the page and try again.');
    }
    function updateCounts() {
        const unread = notifications.filter((item) => item.unread).length;
        app.querySelector('[data-unread-count]').textContent = `${unread} unread`;
        app.querySelector('[data-filter-count="all"]').textContent = notifications.length;
        app.querySelector('[data-filter-count="unread"]').textContent = unread;
        app.querySelector('[data-filter-count="read"]').textContent = notifications.length - unread;
    }
    function render() {
        const visible = notifications.filter((item) => activeFilter === 'all' || (activeFilter === 'unread' ? item.unread : !item.unread));
        list.replaceChildren();
        visible.forEach((item) => {
            const row = document.createElement('article'); row.className = `notification-row ${item.unread ? 'is-unread' : 'is-read'}`;
            row.innerHTML = `<span class="notification-dot" aria-hidden="true"></span><button type="button" class="notification-main"> <span class="notification-icon notification-icon--${esc(item.tone)}">${icons[item.icon] || icons.bell}</span><span class="notification-copy"><strong>${item.unread ? '<span class="ms-sr">Unread: </span>' : ''}${esc(item.title)}</strong><span>${esc(item.description)}</span><small>${esc(item.time)}</small></span></button><div class="notification-actions"><button type="button" class="notification-action notification-action--read" aria-label="Mark as read" ${item.unread ? '' : 'disabled'}>✓</button><button type="button" class="notification-action notification-action--dismiss" aria-label="Dismiss">×</button></div>`;
            row.querySelector('.notification-main').addEventListener('click', () => open(item));
            row.querySelector('[aria-label="Mark as read"]').addEventListener('click', () => markRead(item));
            row.querySelector('[aria-label="Dismiss"]').addEventListener('click', () => dismiss(item));
            list.append(row);
        });
        const empty = app.querySelector('[data-notification-empty]'); empty.hidden = visible.length > 0;
        empty.textContent = notifications.length ? 'No notifications in this view.' : 'You’re all caught up.';
        updateCounts();
    }
    async function markRead(item) {
        try { await send(app.dataset.readTemplate.replace('__ID__', encodeURIComponent(item.id))); item.unread = false; render(); toast('Notification marked as read.'); }
        catch (error) { toast(error.message); }
    }
    async function dismiss(item) {
        try { await send(app.dataset.dismissTemplate.replace('__ID__', encodeURIComponent(item.id)), 'DELETE'); notifications = notifications.filter((row) => row.id !== item.id); if (detail.open && active?.id === item.id) detail.close(); render(); toast('Notification dismissed.'); }
        catch (error) { toast(error.message); }
    }
    function open(item) {
        active = item;
        const icon = app.querySelector('[data-detail-icon]');
        icon.className = `notification-detail__icon notification-icon--${esc(item.tone)}`;
        icon.innerHTML = icons[item.icon] || icons.bell;
        app.querySelector('[data-detail-category]').textContent = item.category;
        app.querySelector('[data-detail-title]').textContent = item.title;
        app.querySelector('[data-detail-description]').textContent = item.description;
        app.querySelector('[data-detail-time]').textContent = item.time;
        const destination = app.querySelector('[data-detail-open]');
        destination.href = item.url || '#';
        destination.hidden = !item.url;
        app.querySelector('[data-detail-mark-read]').disabled = !item.unread;
        app.querySelector('[data-detail-mark-read]').textContent = item.unread ? 'Mark as read' : 'Read';
        if (typeof detail.showModal === 'function') detail.showModal();
        if (item.unread) markRead(item);
    }

    filters.forEach((button) => button.addEventListener('click', () => { activeFilter = button.dataset.filter; filters.forEach((item) => item.setAttribute('aria-pressed', String(item === button))); render(); }));
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => selectTab(tab));
        tab.addEventListener('keydown', (event) => { const next = { ArrowRight: (index + 1) % tabs.length, ArrowLeft: (index + tabs.length - 1) % tabs.length, Home: 0, End: tabs.length - 1 }[event.key]; if (next === undefined) return; event.preventDefault(); selectTab(tabs[next]); tabs[next].focus(); });
    });
    function selectTab(tab) { activeChannel = tab.dataset.channel; tabs.forEach((item) => { const on = item === tab; item.setAttribute('aria-selected', String(on)); item.tabIndex = on ? 0 : -1; app.querySelector(`[data-channel-panel="${item.dataset.channel}"]`).classList.toggle('is-inactive', !on); }); }
    app.querySelector('[data-mark-all]').addEventListener('click', async () => { try { await send(app.dataset.readAllUrl); notifications.forEach((item) => { item.unread = false; }); render(); toast('All notifications marked as read.'); } catch (error) { toast(error.message); } });
    app.querySelector('[data-close-detail]').addEventListener('click', () => detail.close());
    app.querySelector('[data-detail-mark-read]').addEventListener('click', () => { if (active?.unread) markRead(active); });
    app.querySelector('[data-detail-dismiss]').addEventListener('click', () => { if (active) dismiss(active); });
    detail.addEventListener('click', (event) => { if (event.target === detail) detail.close(); });
    render();
}
