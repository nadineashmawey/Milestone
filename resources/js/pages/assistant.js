// The course assistant. The conversation exists only on this page: nothing is stored, here or on the server (FR-110).
const form = document.querySelector('[data-ask-form]');

if (form) {
    const log = document.querySelector('[data-ask-log]');
    const field = form.elements.namedItem('question');
    const send = form.querySelector('[data-ask-send]');
    const text = JSON.parse(form.dataset.messages);

    const add = (parent, tag, className, content) => {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (content) element.textContent = content; // never HTML: answers and document titles are untrusted
        parent.append(element);
        return element;
    };

    const showAnswer = (card, result) => {
        add(card, 'p', 'ask-answer', result.answer);
        add(card, 'h3', '', text.sources);
        const list = add(card, 'ol', 'ask-sources');
        for (const source of result.references) {
            const item = add(list, 'li');
            item.value = source.number;
            const link = add(item, 'a', '', `${source.title}, ${source.label}`);
            link.href = source.href;
            add(item, 'p', 'work-meta', `“${source.excerpt}”`);
        }
    };

    const showState = (card, state) => {
        card.classList.add(`is-${state}`);
        add(card, 'p', '', text[state]);
        if (state === 'no_evidence' || state === 'error') add(card, 'a', '', text.help).href = form.dataset.help;
    };

    const stateOf = (status) => ({ 401: 'access_denied', 403: 'access_denied', 419: 'access_denied', 422: 'invalid', 429: 'busy' })[status] ?? 'error';

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const question = field.value.trim();
        if (send.disabled) return;
        document.querySelector('[data-ask-empty]')?.remove();
        const turn = add(log, 'article', 'ask-turn');
        const asked = add(turn, 'p', 'ask-question');
        add(asked, 'span', 'ms-sr', `${text.you}: `);
        asked.append(question);
        const card = add(turn, 'div', 'ask-card');
        const waiting = add(card, 'p', 'ask-loading', text.loading);
        const slow = setTimeout(() => { waiting.textContent = text.slow; }, 10000);
        send.disabled = true;
        log.setAttribute('aria-busy', 'true');
        turn.scrollIntoView({ block: 'nearest' });

        let state = 'error';
        let result = {};
        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
            result = await response.json().catch(() => ({}));
            state = response.ok ? result.state : stateOf(response.status);
        } catch { /* no connection: the error state */ }
        clearTimeout(slow);
        waiting.remove();
        if (state === 'answered') showAnswer(card, result);
        else showState(card, text[state] ? state : 'error');
        if (['answered', 'no_evidence', 'unavailable_source'].includes(state)) field.value = '';
        send.disabled = false;
        log.setAttribute('aria-busy', 'false');
        turn.scrollIntoView({ block: 'nearest' });
        field.focus({ preventScroll: true });
    });

    // Enter asks; Shift+Enter starts a new line.
    field.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            form.requestSubmit();
        }
    });
}
