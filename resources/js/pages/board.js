// The team board: saving without a page reload, a side panel for a task, dragging cards, and one column at a time on
// phones. Every form and link also works without this file.

const root = document.querySelector('[data-board]');

if (root) {
    const panel = root.querySelector('[data-task-panel]');
    const panelBody = panel.querySelector('[data-task-panel-body]');
    const panelAlerts = panel.querySelector('[data-task-panel-alerts]');
    let openTask = null;
    let opener = null;
    let column = 'to_do';

    const page = async (url, options = {}) => {
        const response = await fetch(url, { credentials: 'same-origin', ...options });
        if (!response.ok) throw new Error(String(response.status));
        return new DOMParser().parseFromString(await response.text(), 'text/html');
    };

    const showColumn = (name) => {
        column = name;
        root.querySelectorAll('[data-column]').forEach((section) => section.classList.toggle('is-shown', section.dataset.column === name));
        root.querySelectorAll('[data-column-tab]').forEach((tab) => tab.setAttribute('aria-pressed', String(tab.dataset.columnTab === name)));
    };

    // A "saved" message goes away by itself; an error stays until the next action.
    let fading;
    const fadeAlerts = () => {
        clearTimeout(fading);
        fading = setTimeout(() => root.querySelector('#work-alerts .ms-alert--success')?.remove(), 8000);
    };

    // Only the parts marked data-live are replaced, so open sections and half-written text elsewhere stay as they are.
    const refresh = (next) => {
        root.querySelectorAll('[data-live]').forEach((part) => {
            const fresh = next.getElementById(part.id);
            if (fresh) part.innerHTML = fresh.innerHTML;
        });
        showColumn(column);
        fadeAlerts();
    };

    const openPanel = async (url) => {
        const next = await page(url);
        const task = next.querySelector('[data-task]');
        if (!task) throw new Error('no task');
        openTask = url;
        panelBody.replaceChildren(task);
        panel.querySelector('[data-task-panel-page]').href = url;
        if (!panel.open) panel.showModal();
    };

    root.addEventListener('click', (event) => {
        const tab = event.target.closest('[data-column-tab]');
        if (tab) { showColumn(tab.dataset.columnTab); return; }

        if (event.target === panel || event.target.closest('[data-task-panel-close]')) { panel.close(); return; }

        const link = event.target.closest('a');
        if (!link) return;
        if (panel.contains(link) && link.hash === '#blockers') { panel.close(); return; }
        if (!link.hasAttribute('data-task-link') || event.ctrlKey || event.metaKey || event.shiftKey || event.button) return;
        event.preventDefault();
        opener = link.dataset.taskLink;
        panelAlerts.replaceChildren();
        openPanel(link.href).then(() => {
            if (link.hash) panel.querySelector(link.hash)?.scrollIntoView({ block: 'center' });
        }).catch(() => { window.location.assign(link.href); });
    });

    panel.addEventListener('close', () => {
        openTask = null;
        panelBody.replaceChildren();
        root.querySelector(`[data-task-link="${opener}"]`)?.focus();
    });

    root.addEventListener('submit', async (event) => {
        const form = event.target;
        if (event.defaultPrevented || form.method !== 'post') return;
        event.preventDefault();
        const data = new FormData(form, event.submitter);
        const inPanel = panel.contains(form);
        const focused = form.closest('[data-task-card]')?.dataset.taskCard;
        const button = event.submitter;
        if (button) button.disabled = true;
        root.setAttribute('aria-busy', 'true');
        try {
            const next = await page(form.action, { method: 'POST', body: data });
            // Some task forms answer with the task page. The board behind the panel is then loaded separately.
            const onBoard = next.querySelector('[data-board]') !== null;
            if (!onBoard && !next.querySelector('[data-task]')) throw new Error('signed out');
            const alerts = [...next.querySelectorAll('#work-alerts .ms-alert, .work-task-page > .ms-alert')];
            const failed = alerts.some((alert) => alert.classList.contains('ms-alert--error'));
            refresh(onBoard ? next : await page(window.location.href));
            if (inPanel) {
                // After an error the typed text stays; otherwise the panel shows the saved task.
                if (!failed) await openPanel(openTask);
                panelAlerts.replaceChildren(...alerts);
                panelAlerts.scrollIntoView({ block: 'nearest' });
            } else {
                if (!failed) form.reset();
                // The card was redrawn, so focus goes back to it rather than to the top of the page.
                if (focused) root.querySelector(`[data-task-link="${focused}"]`)?.focus({ preventScroll: true });
            }
        } catch {
            // A lost session or connection: load the page again so the person sees what is really saved.
            window.location.reload();
        } finally {
            if (button) button.disabled = false;
            root.removeAttribute('aria-busy');
        }
    });

    // Dragging is a shortcut for the buttons on the card, so it can only do what those buttons allow.
    let dragged = null;
    const moveTo = (section) => dragged?.querySelector(`form input[name=status][value="${section.dataset.column}"]`)?.form;

    root.addEventListener('dragstart', (event) => {
        dragged = event.target.closest?.('[data-task-card]');
        if (!dragged) return;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', dragged.dataset.taskCard);
        dragged.classList.add('is-dragged');
        root.querySelectorAll('[data-column]').forEach((section) => section.classList.toggle('can-drop', Boolean(moveTo(section))));
    });
    root.addEventListener('dragover', (event) => {
        const section = event.target.closest('[data-column]');
        if (section && moveTo(section)) event.preventDefault();
    });
    root.addEventListener('drop', (event) => {
        const section = event.target.closest('[data-column]');
        const form = section && moveTo(section);
        if (!form) return;
        event.preventDefault();
        form.requestSubmit();
    });
    root.addEventListener('dragend', () => {
        dragged?.classList.remove('is-dragged');
        dragged = null;
        root.querySelectorAll('.can-drop').forEach((section) => section.classList.remove('can-drop'));
    });

    root.classList.add('has-tabs');
    showColumn(column);
    fadeAlerts();
}
