// Zina's signed-in pages. Everything works without this file; it only adds the interactive layer.

const root = document.querySelector('.as');

if (root) {
    initDialogs(root);
    initUnsavedWarning(root);
    initCopyButtons(root);
    initBusyForms(root);
    initTour(root);
}

// The welcome tour: a modal dialog whose spotlight moves over the part of the page each step is about.
function initTour(root) {
    const tour = root.querySelector('[data-as-tour]');
    if (!tour) return;
    const card = tour.querySelector('[data-as-tour-card]');
    const spot = tour.querySelector('[data-as-tour-spot]');
    const steps = [...tour.querySelectorAll('[data-as-tour-step]')];
    const next = tour.querySelector('[data-as-tour-next]');
    let current = 0;

    const visible = (selector) => selector && [...document.querySelectorAll(selector)].find((element) => element.getClientRects().length);

    const place = () => {
        const target = visible(steps[current].dataset.target);
        const gap = 18;
        spot.classList.toggle('has-target', Boolean(target));
        if (!target) {
            Object.assign(spot.style, { top: '50%', left: '50%', width: '0', height: '0' });
            Object.assign(card.style, { top: '50%', left: '50%', transform: 'translate(-50%, -50%)' });
            return;
        }
        const box = target.getBoundingClientRect();
        Object.assign(spot.style, { top: `${box.top - 6}px`, left: `${box.left - 6}px`, width: `${box.width + 12}px`, height: `${box.height + 12}px` });
        const below = box.bottom + gap + card.offsetHeight < window.innerHeight;
        const top = below ? box.bottom + gap : Math.max(16, box.top - gap - card.offsetHeight);
        const left = Math.max(16, Math.min(box.left, window.innerWidth - card.offsetWidth - 16));
        Object.assign(card.style, { top: `${top}px`, left: `${left}px`, transform: 'none' });
    };

    const show = (index) => {
        current = index;
        steps.forEach((step, position) => { step.hidden = position !== index; });
        tour.setAttribute('aria-labelledby', `as-tour-title-${index}`);
        next.textContent = index === steps.length - 1 ? 'Finish' : 'Next';
        place();
        steps[index].querySelector('h2').focus();
    };

    // Saved in the background, so finishing or skipping never reloads the page.
    const finish = () => {
        tour.close();
        fetch(card.action, { method: 'POST', body: new FormData(card), redirect: 'manual' }).catch(() => {});
    };

    next.addEventListener('click', () => (current === steps.length - 1 ? finish() : show(current + 1)));
    card.addEventListener('submit', (event) => { event.preventDefault(); finish(); });
    tour.addEventListener('cancel', (event) => { event.preventDefault(); finish(); });
    window.addEventListener('resize', () => { if (tour.open) place(); });

    tour.showModal();
    show(0);
}

// Confirm dialogs. Trigger links point at ?confirm=<id> so they still work without JavaScript.
function initDialogs(root) {
    const dialogs = new Map([...root.querySelectorAll('[data-as-dialog]')].map((dialog) => [dialog.id, dialog]));
    let opener = null;

    const close = (dialog) => {
        dialog.close();
        if (dialog.hasAttribute('data-as-dialog-static')) {
            dialog.removeAttribute('data-as-dialog-static');
            const url = new URL(window.location.href);
            url.searchParams.delete('confirm');
            window.history.replaceState(null, '', url);
        }
        opener?.focus();
        opener = null;
    };

    root.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-as-dialog-open]');
        if (trigger) {
            const dialog = dialogs.get(trigger.dataset.asDialogOpen);
            if (!dialog) return;
            event.preventDefault();
            opener = trigger;
            dialog.showModal();
            return;
        }
        const closer = event.target.closest('[data-as-dialog-close]');
        if (closer) {
            event.preventDefault();
            close(closer.closest('dialog'));
        }
    });

    dialogs.forEach((dialog) => {
        // The server rendered this one open (no-JS fallback). Reopen it as a real modal for focus trapping.
        if (dialog.hasAttribute('data-as-dialog-static') && dialog.open) {
            dialog.close();
            dialog.showModal();
        }
        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            close(dialog);
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) close(dialog);
        });
    });
}

// Forms marked data-as-unsaved warn before leaving with changes and show an inline "Unsaved changes" note.
function initUnsavedWarning(root) {
    root.querySelectorAll('form[data-as-unsaved]').forEach((form) => {
        const status = form.querySelector('[data-as-unsaved-status]');
        const snapshot = () => new URLSearchParams(new FormData(form)).toString();
        const initial = snapshot();
        let dirty = false;
        let submitting = false;

        const update = () => {
            dirty = snapshot() !== initial;
            if (status) status.hidden = !dirty;
        };

        form.addEventListener('input', update);
        form.addEventListener('change', update);
        form.addEventListener('reset', () => setTimeout(update));
        form.addEventListener('submit', () => { submitting = true; });
        window.addEventListener('beforeunload', (event) => {
            if (!dirty || submitting) return;
            event.preventDefault();
            event.returnValue = '';
        });
    });
}

function initCopyButtons(root) {
    const live = document.createElement('p');
    live.className = 'as-sr';
    live.setAttribute('aria-live', 'polite');
    root.append(live);

    root.querySelectorAll('[data-as-copy]').forEach((button) => {
        button.hidden = false;
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(button.dataset.asCopy);
                live.textContent = 'Copied to the clipboard.';
            } catch {
                live.textContent = 'Couldn’t copy. Select the text and copy it instead.';
            }
        });
    });
}

// Submit buttons with data-as-busy show a spinner and stop double submits.
function initBusyForms(root) {
    root.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const button = event.submitter;
            if (!button || !button.hasAttribute('data-as-busy')) return;
            const spinner = document.createElement('span');
            spinner.className = 'ms-spinner';
            spinner.setAttribute('aria-hidden', 'true');
            button.replaceChildren(spinner, document.createTextNode(button.dataset.asBusy || 'Saving…'));
            button.classList.add('ms-button--loading');
            button.setAttribute('aria-busy', 'true');
            // Disable after this tick so the browser still sends the button's name and value.
            setTimeout(() => { button.disabled = true; });
        });
    });

    window.addEventListener('pageshow', (event) => {
        if (event.persisted) window.location.reload();
    });
}
