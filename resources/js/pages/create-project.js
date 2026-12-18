const wizard = document.querySelector('[data-project-wizard]');
if (wizard) {
    const form = wizard.querySelector('form');
    const panels = [...wizard.querySelectorAll('[data-panel]')];
    const steps = [...wizard.querySelectorAll('[data-step]')];
    const error = wizard.querySelector('[data-error]');
    let step = 0;
    const value = name => form.elements.namedItem(name)?.value ?? '';
    const rows = selector => [...form.querySelectorAll(`${selector} [data-row]`)];
    const weight = () => rows('[data-milestones]').reduce((sum, row) => sum + Number(row.querySelector('[data-weight-input]').value), 0);
    const status = message => { wizard.querySelector('[data-status]').textContent = message; };
    let firstInvalid = null;
    function fieldMessage(input) {
        if (input.validity.valueMissing) {
            if (input.type === 'date') return 'Choose a date using the date picker.';
            if (input.type === 'number') return 'Enter a whole number.';
            return 'This field is required.';
        }
        if (input.validity.rangeUnderflow) return `Enter at least ${input.min}.`;
        if (input.validity.rangeOverflow) return `Enter no more than ${input.max}.`;
        if (input.validity.badInput || input.validity.typeMismatch) return 'Enter a valid value in the requested format.';
        return input.validationMessage || 'Check this value.';
    }
    function feedback(input, message = input.validity.valid ? '' : fieldMessage(input)) {
        let note = input.nextElementSibling;
        if (!note?.matches('[data-live-error]')) {
            note = document.createElement('small');
            note.dataset.liveError = '';
            note.className = 'cp-field-error';
            note.id = `field-feedback-${++feedback.count}`;
            input.insertAdjacentElement('afterend', note);
        }
        note.textContent = message;
        note.hidden = !message;
        input.setAttribute('aria-invalid', message ? 'true' : 'false');
        if (message) input.setAttribute('aria-errormessage', note.id);
        else input.removeAttribute('aria-errormessage');
    }
    feedback.count = 0;
    const courseSelect = form.elements.namedItem('course');
    const semesterSelect = form.elements.namedItem('semester');
    function syncDates() {
        const ranges = JSON.parse(courseSelect.selectedOptions[0]?.dataset.ranges || '[]');
        const range = ranges.find(item => item.name === semesterSelect.value);
        const hint = wizard.querySelector('[data-semester-range]');
        hint.textContent = range?.start && range?.end ? `Allowed dates ${range.start} to ${range.end}.` : 'Select a course with an assigned semester.';
        form.querySelectorAll('input[type=date]').forEach(input => {
            input.min = range?.start || '';
            input.max = range?.end || '';
        });
    }
    function syncSemesters() {
        const previous = semesterSelect.value;
        const periods = JSON.parse(courseSelect.selectedOptions[0]?.dataset.periods || '[]');
        semesterSelect.replaceChildren(...periods.map(name => new Option(name, name)));
        if (periods.includes(previous)) semesterSelect.value = previous;
        syncDates();
    }
    syncSemesters();
    courseSelect.addEventListener('change', syncSemesters);
    semesterSelect.addEventListener('change', syncDates);
    function explainFormation() {
        const descriptions = {
            'Students choose': 'Students can request teammates. You can also manage teams from Teams.',
            'Professor assigns': 'Create teams and assign students from the Teams page.',
            'Random': 'Use Place everyone at random on the Teams page to distribute students.',
        };
        wizard.querySelector('[data-formation-help]').textContent = descriptions[value('formation')] || '';
    }
    explainFormation();
    form.elements.namedItem('formation').addEventListener('change', explainFormation);
    function validate(index) {
        firstInvalid = null;
        const invalid = [...panels[index].querySelectorAll('input,select,textarea')].find(input => !input.checkValidity());
        if (invalid) { firstInvalid = invalid; feedback(invalid); return 'Please check the highlighted field.'; }
        if (index === 1 && (!rows('[data-milestones]').length || weight() !== 100)) return 'Milestone weights must total 100%, with at least one milestone.';
        if (index === 1) {
            let previous = '';
            for (const row of rows('[data-milestones]')) {
                const date = row.querySelector('input[type=date]');
                if (previous && date.value <= previous) {
                    firstInvalid = date;
                    feedback(date, 'Choose a date after the previous milestone.');
                    return 'Milestones must be in date order.';
                }
                previous = date.value;
            }
        }
        if (index === 2) {
            const criteria = rows('[data-criteria]');
            const total = criteria.reduce((sum, row) => sum + Number(row.querySelector('input[type=number]').value), 0);
            if (criteria.length && total !== Number(value('grade'))) return 'Rubric points must equal the total project grade, or remove all criteria to use no rubric.';
        }
        if (index === 3 && Number(value('team_min')) > Number(value('team_max'))) {
            firstInvalid = form.elements.namedItem('team_max');
            feedback(firstInvalid, 'Maximum team size must be at least the minimum.');
            return 'Minimum team size cannot exceed maximum team size.';
        }
        if (index === 3 && value('team_deadline')) {
            const firstMilestone = rows('[data-milestones]')[0]?.querySelector('input[type=date]')?.value;
            if (firstMilestone && value('team_deadline') >= firstMilestone) {
                firstInvalid = form.elements.namedItem('team_deadline');
                feedback(firstInvalid, 'Choose a date before the first milestone.');
                return 'The team-choosing deadline must come before the first milestone.';
            }
        }
        return '';
    }
    function updateSummary() {
        const milestones = rows('[data-milestones]');
        const dates = milestones.map(row => row.querySelector('input[type=date]').value).filter(Boolean).sort();
        const dateLabel = date => new Date(`${date}T12:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
        const summary = {
            course: courseSelect.selectedOptions[0]?.textContent.trim() || 'No course selected', project: value('title') || 'Untitled project',
            milestones: `${milestones.length} · ${!dates.length ? 'No deadlines' : dates[0] === dates.at(-1) ? dateLabel(dates[0]) : `${dateLabel(dates[0])} to ${dateLabel(dates.at(-1))}`}`,
            teams: `${value('team_min')}–${value('team_max')} students · ${value('leftover')}`,
            ta: `${form.querySelectorAll('[name="tas[]"]:checked').length} assigned TAs · ${value('permission')}`, grading: `${value('grade')} points · ${rows('[data-criteria]').length ? 'Optional rubric' : 'No rubric'}`,
        };
        Object.entries(summary).forEach(([key, text]) => { wizard.querySelector(`[data-summary=${key}]`).textContent = text; });
        const badge = wizard.querySelector('[data-weight]');
        badge.textContent = `${weight()}% total`;
        badge.classList.toggle('ms-badge--success', weight() === 100);
        badge.classList.toggle('ms-badge--danger', weight() !== 100);
        const readiness = wizard.querySelectorAll('[data-readiness]');
        readiness[1].lastElementChild.textContent = `${milestones.length} milestones · ${weight()}%`;
        readiness[2].lastElementChild.textContent = `Rubric · ${value('grade')} points`;
        readiness[3].lastElementChild.textContent = `Teams · ${value('team_min')}–${value('team_max')} members`;
    }
    const publish = wizard.querySelector('[data-publish]');
    const confirmation = wizard.querySelector('[data-review-confirm]');
    const primaryHelp = wizard.querySelector('[data-primary-help]');
    function updatePrimary() {
        publish.disabled = step !== 5 || !confirmation.checked;
        primaryHelp.textContent = step !== 5 ? 'Open Review and confirm to continue.' :
            confirmation.checked ? 'Confirmed. You can continue.' : 'Check the confirmation box to enable the primary action.';
    }
    confirmation.addEventListener('change', updatePrimary);
    function show(next, focus = true) {
        if (next > step) {
            for (let i = 0; i < next; i++) {
                const message = validate(i);
                if (message) { const invalid = firstInvalid; show(i); error.textContent = message; error.hidden = false; invalid?.focus(); return; }
            }
        }
        step = next;
        error.hidden = true;
        panels.forEach((panel, i) => { panel.hidden = i !== step; });
        steps.forEach((button, i) => {
            button.toggleAttribute('aria-current', i === step);
            if (i === step) button.setAttribute('aria-current', 'step');
            button.classList.toggle('is-done', i < step);
            button.firstElementChild.textContent = i < step ? '✓' : i + 1;
        });
        wizard.querySelector('[data-back]').disabled = step === 0;
        wizard.querySelector('[data-next]').hidden = step === 5;
        const percentage = Math.round((step + 1) / 6 * 100);
        wizard.querySelector('[data-progress]').textContent = `${percentage}%`;
        const ring = wizard.querySelector('.cp-ring');
        ring.style.setProperty('--progress', `${percentage}%`);
        ring.setAttribute('aria-valuenow', percentage);
        wizard.querySelectorAll('[data-readiness]').forEach((item, i) => {
            item.classList.toggle('is-ready', i <= step);
            item.firstElementChild.textContent = i <= step ? '✓' : '◷';
        });
        updateSummary();
        updatePrimary();
        if (focus) panels[step].querySelector('h2').focus({ preventScroll: true });
    }
    steps.forEach(button => button.addEventListener('click', () => show(Number(button.dataset.step))));
    wizard.querySelector('[data-next]').addEventListener('click', () => show(Math.min(5, step + 1)));
    wizard.querySelector('[data-back]').addEventListener('click', () => show(Math.max(0, step - 1)));
    // Only "Save as draft" and the confirmed "Publish project" send the form; Enter moves to the next step.
    let submitting = false;
    let saving = null;
    form.addEventListener('submit', event => {
        const intent = event.submitter?.value;
        if (intent !== 'draft' && intent !== 'publish') { event.preventDefault(); if (step < 5) show(step + 1); return; }
        // One project per page: a second click while the first is on its way does nothing.
        if (submitting) { event.preventDefault(); return; }
        submitting = true;
        clearTimeout(timer);
        saving?.abort();
        const buttons = [...wizard.querySelectorAll('[data-publish], [data-confirm-publish], [data-save-draft], [data-next], [data-back]')];
        buttons.forEach(button => { button.disabled = true; });
        event.submitter.setAttribute('aria-busy', 'true');
        event.submitter.classList.add('ms-button--loading');
        event.submitter.insertAdjacentHTML('afterbegin', '<span class="ms-spinner" aria-hidden="true"></span>');
        status(intent === 'publish' ? 'Publishing your project…' : 'Saving your draft…');
        // Disabled buttons aren't sent, so the chosen action travels in a hidden field.
        const chosen = document.createElement('input');
        chosen.type = 'hidden'; chosen.name = 'intent'; chosen.value = intent;
        form.append(chosen);
    });
    form.addEventListener('input', updateSummary);
    form.addEventListener('focusout', event => {
        if (event.target.matches('input[required], select[required], textarea[required], input[type=number]')) {
            event.target.dataset.touched = 'true';
            feedback(event.target);
        }
    });
    form.addEventListener('input', event => {
        if (event.target.dataset.touched) feedback(event.target);
        if (['team_min', 'team_max'].includes(event.target.name)) {
            const max = form.elements.namedItem('team_max');
            if (max.dataset.touched) feedback(max, Number(value('team_min')) > Number(value('team_max')) ? 'Maximum team size must be at least the minimum.' : (max.validity.valid ? '' : fieldMessage(max)));
        }
    });

    // FR-17: the draft saves itself a moment after the last change. The entries stay on the page if saving fails.
    let timer;
    const autosave = async () => {
        if (submitting || value('title').trim().length < 3) return;
        const data = new FormData(form);
        data.delete('brief');
        data.set('intent', 'draft');
        saving = new AbortController();
        try {
            const response = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' }, signal: saving.signal });
            if (response.status === 422) { status('Not saved yet. Some entries need fixing first.'); return; }
            if (!response.ok) throw new Error(response.status);
            const saved = await response.json();
            // The first save creates the draft; later saves update it, whether automatic or by button.
            if (!form.elements.namedItem('_method')) {
                form.action = saved.action;
                form.insertAdjacentHTML('afterbegin', '<input type="hidden" name="_method" value="PUT">');
            }
            status(`Draft saved at ${saved.saved_at}`);
        } catch (failure) {
            if (failure.name === 'AbortError') return;
            status('Couldn’t save the draft. Your entries are still here, and we’ll try again.');
            timer = setTimeout(autosave, 15000);
        } finally { saving = null; }
    };
    const queueAutosave = () => {
        if (!wizard.hasAttribute('data-autosave') || submitting) return;
        clearTimeout(timer);
        timer = setTimeout(() => (saving ? queueAutosave() : autosave()), 3000);
    };
    form.addEventListener('input', queueAutosave);
    function renumber() {
        [['[data-milestones]', 'milestones'], ['[data-criteria]', 'criteria']].forEach(([selector, name]) => {
            rows(selector).forEach((row, index) => {
                row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace(new RegExp(`${name}\\[\\d+\\]`), `${name}[${index}]`); });
                const number = row.querySelector('[data-milestone-number]');
                if (number) number.textContent = `M${index + 1}`;
            });
        });
        updateSummary();
    }
    // Keep a template even when every row is removed.
    const templates = Object.fromEntries([['goal', '[data-goals]'], ['milestone', '[data-milestones]'], ['criterion', '[data-criteria]']].map(([name, selector]) => [name, { selector, row: form.querySelector(`${selector} [data-row]`).cloneNode(true) }]));
    form.addEventListener('click', event => {
        const remove = event.target.closest('[data-remove]');
        if (remove) { remove.closest('[data-row]').remove(); renumber(); queueAutosave(); }
        const add = event.target.closest('[data-add]');
        if (!add) return;
        const template = templates[add.dataset.add];
        const row = template.row.cloneNode(true);
        row.querySelectorAll('input').forEach(input => { input.value = input.type === 'number' ? '1' : ''; });
        form.querySelector(template.selector).append(row);
        if (add.dataset.add === 'milestone') syncDates();
        renumber();
        row.querySelector('input').focus();
    });
    wizard.querySelector('[data-brief]').addEventListener('change', event => {
        const file = event.target.files[0];
        if (!file) return;
        if (!file.name.toLowerCase().endsWith('.pdf')) { event.target.value = ''; status('Please choose a PDF file.'); return; }
        wizard.querySelector('[data-brief-label]').textContent = `${file.name} selected · will be saved with this project`;
        status('PDF selected. It will be stored securely when you save the project.');
    });
    const dialog = wizard.querySelector('dialog');
    publish.addEventListener('click', () => {
        if (!confirmation.checked) return;
        for (let i = 0; i < 5; i++) {
            const message = validate(i);
            if (message) { const invalid = firstInvalid; show(i); error.textContent = message; error.hidden = false; invalid?.focus(); return; }
        }
        const course = form.elements.namedItem('course');
        wizard.querySelector('[data-confirm-text]').textContent = publish.textContent.trim() === 'Save changes'
            ? 'Project students will be notified if milestone deadlines, team rules or the rubric change.'
            : `“${value('title')}” goes live in ${course?.selectedOptions[0]?.textContent ?? 'the course'}. Selected participants and course students will be notified.`;
        dialog.showModal();
    });
    wizard.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    // After a server-side error, open on the step that has it; the error summary is already shown.
    const initial = Number(wizard.dataset.initialStep || 0);
    const serverError = !error.hidden ? error.textContent : '';
    show(0, false);
    if (initial > 0) { step = initial; show(initial, false); }
    if (serverError) {
        error.textContent = serverError; error.hidden = false;
        (panels[step].querySelector('[aria-invalid="true"]') || error).focus?.();
    }
}
