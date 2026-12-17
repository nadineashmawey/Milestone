const adminNativeSelects = [...document.querySelectorAll('.page select:not([multiple]), .ta-page select:not([multiple])')]
    .filter((select) => !select.closest('.assignment-detail') && !select.dataset.nativeSelect);

function enhanceAdminSelect(select) {
    if (select.dataset.enhancedSelect === 'true') return;
    select.dataset.enhancedSelect = 'true';
    const dropdown = document.createElement('div');
    dropdown.className = 'select admin-enhanced-select';
    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'select-trigger';
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.innerHTML = '<span data-select-value></span><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m7 10 5 5 5-5" /></svg>';
    const menu = document.createElement('div');
    menu.className = 'select-menu';
    menu.setAttribute('role', 'listbox');
    menu.hidden = true;
    select.parentNode.insertBefore(dropdown, select);
    dropdown.append(select, trigger, menu);
    select.classList.add('admin-enhanced-select__native');
    const label = trigger.querySelector('[data-select-value]');
    const close = () => { menu.hidden = true; trigger.setAttribute('aria-expanded', 'false'); };
    const sync = () => {
        label.textContent = select.options[select.selectedIndex]?.textContent || 'Choose an option';
        [...menu.children].forEach((option, index) => option.setAttribute('aria-selected', String(index === select.selectedIndex)));
        trigger.classList.toggle('is-placeholder', !select.value);
        trigger.classList.toggle('invalid', select.classList.contains('invalid') || select.getAttribute('aria-invalid') === 'true');
    };
    const render = () => {
        menu.replaceChildren();
        [...select.options].forEach((nativeOption, index) => {
            const option = document.createElement('button');
            option.type = 'button'; option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', String(index === select.selectedIndex));
            option.textContent = nativeOption.textContent; option.disabled = nativeOption.disabled;
            option.addEventListener('click', () => {
                select.value = nativeOption.value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
                sync(); close(); trigger.focus();
            });
            option.addEventListener('keydown', (event) => {
                const options = [...menu.querySelectorAll('[role="option"]:not(:disabled)')];
                const current = options.indexOf(option);
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    const next = current + (event.key === 'ArrowDown' ? 1 : -1);
                    options[(next + options.length) % options.length]?.focus();
                }
                if (event.key === 'Escape') { close(); trigger.focus(); }
            });
            menu.append(option);
        });
        sync();
    };
    trigger.addEventListener('click', () => {
        const opening = menu.hidden;
        document.querySelectorAll('.admin-enhanced-select .select-menu').forEach((other) => { if (other !== menu) other.hidden = true; });
        document.querySelectorAll('.admin-enhanced-select .select-trigger').forEach((other) => { if (other !== trigger) other.setAttribute('aria-expanded', 'false'); });
        menu.hidden = !opening; trigger.setAttribute('aria-expanded', String(opening));
        if (opening) menu.querySelector('[aria-selected="true"]')?.focus();
    });
    select.addEventListener('change', sync);
    select.form?.addEventListener('reset', () => window.setTimeout(sync));
    new MutationObserver(render).observe(select, { childList: true, subtree: true });
    new MutationObserver(sync).observe(select, { attributes: true, attributeFilter: ['class', 'aria-invalid'] });
    render();
}

window.enhanceAdminSelect = enhanceAdminSelect;

adminNativeSelects.forEach(enhanceAdminSelect);
new MutationObserver((records) => {
    records.flatMap((record) => [...record.addedNodes]).forEach((node) => {
        if (!(node instanceof Element)) return;
        const selects = [node, ...node.querySelectorAll('select:not([multiple])')].filter((item) => item.matches?.('select:not([multiple])'));
        selects.filter((select) => (select.closest('.page') || select.closest('.ta-page')) && !select.closest('.assignment-detail') && !select.dataset.nativeSelect).forEach(enhanceAdminSelect);
    });
}).observe(document.body, {childList: true, subtree: true});
document.querySelectorAll('.select .select-trigger').forEach((trigger) => {
    if (trigger.querySelector('svg')) return;
    [...trigger.childNodes].forEach((node) => {
        if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) node.remove();
    });
    trigger.insertAdjacentHTML('beforeend', '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="m7 10 5 5 5-5" /></svg>');
});
document.querySelectorAll('.select:not(.admin-enhanced-select)').forEach((dropdown) => {
    const trigger = dropdown.querySelector('.select-trigger');
    const menu = dropdown.querySelector('.select-menu');
    if (!trigger || !menu) return;
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', String(!menu.hidden));
    trigger.addEventListener('click', () => window.setTimeout(() => trigger.setAttribute('aria-expanded', String(!menu.hidden))));
    menu.querySelectorAll('button').forEach((option) => option.addEventListener('click', () => window.setTimeout(() => trigger.setAttribute('aria-expanded', 'false'))));
});
document.addEventListener('click', (event) => {
    if (event.target.closest('.admin-enhanced-select')) return;
    document.querySelectorAll('.admin-enhanced-select .select-menu').forEach((menu) => { menu.hidden = true; });
    document.querySelectorAll('.admin-enhanced-select .select-trigger').forEach((trigger) => trigger.setAttribute('aria-expanded', 'false'));
});

window.dashboardConfirm = ({ title = 'Confirm action', message = '', confirmLabel = 'Confirm', danger = false } = {}) => new Promise((resolve) => {
    const dialog = document.querySelector('[data-dashboard-confirm]');
    const overlay = document.querySelector('[data-dashboard-confirm-overlay]');
    if (!dialog || !overlay) { resolve(false); return; }
    const accept = dialog.querySelector('[data-dashboard-confirm-accept]');
    const cancel = dialog.querySelector('[data-dashboard-confirm-cancel]');
    const previousFocus = document.activeElement;
    dialog.querySelector('[data-dashboard-confirm-title]').textContent = title;
    dialog.querySelector('[data-dashboard-confirm-copy]').textContent = message;
    accept.textContent = confirmLabel;
    accept.classList.toggle('danger', danger);
    const finish = (answer) => { dialog.hidden = true; overlay.hidden = true; document.removeEventListener('keydown', onKeydown); previousFocus?.focus?.(); resolve(answer); };
    const onKeydown = (event) => {
        if (event.key === 'Escape') finish(false);
        if (event.key === 'Tab') {
            const controls = [cancel, accept];
            const index = controls.indexOf(document.activeElement);
            if (event.shiftKey && index === 0) { event.preventDefault(); accept.focus(); }
            if (!event.shiftKey && index === controls.length - 1) { event.preventDefault(); cancel.focus(); }
        }
    };
    accept.onclick = () => finish(true);
    cancel.onclick = overlay.onclick = () => finish(false);
    dialog.hidden = false;
    overlay.hidden = false;
    document.addEventListener('keydown', onKeydown);
    cancel.focus();
});
