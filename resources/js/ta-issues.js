const app = document.querySelector('[data-issues-app]');

if (app) {
    const issues = JSON.parse(app.querySelector('[data-issues-json]')?.textContent || '[]');
    const list = app.querySelector('[data-issue-list]');
    const statusNames = { reviewing: 'Professor reviewing', 'in-progress': 'In progress', resolved: 'Resolved' };
    const tones = { reviewing: 'warning', 'in-progress': 'info', resolved: 'success' };
    const escapeHtml = (value) => { const node = document.createElement('span'); node.textContent = value ?? ''; return node.innerHTML; };
    const badge = (text, tone) => `<span class="ms-badge ms-badge--${tone}">${escapeHtml(text)}</span>`;
    let active = issues[0] || null;

    function renderComments(issue) {
        const target = app.querySelector('[data-comment-list]');
        if (!target) return;
        target.replaceChildren();
        issue.comments.forEach((comment) => {
            const article = document.createElement('article'); article.className = 'issue-comment';
            const initials = comment.author.split(/\s+/).map((part) => part[0]).slice(0, 2).join('');
            article.innerHTML = `<span class="comment-avatar">${escapeHtml(initials)}</span><div><p><strong>${escapeHtml(comment.author)}</strong><time>${escapeHtml(comment.date)}</time></p><p>${escapeHtml(comment.body)}</p></div>`;
            target.append(article);
        });
        app.querySelector('[data-comment-count]').textContent = `${issue.comments.length} ${issue.comments.length === 1 ? 'update' : 'updates'}`;
    }

    function selectIssue(issue) {
        active = issue;
        app.querySelectorAll('.issue-card').forEach((card) => {
            const selected = Number(card.dataset.issueId) === issue.id;
            card.classList.toggle('is-selected', selected); card.setAttribute('aria-pressed', String(selected));
        });
        app.querySelector('[data-detail-project]').textContent = issue.project.toUpperCase();
        app.querySelector('[data-detail-title]').textContent = issue.title;
        app.querySelector('[data-detail-reporter]').textContent = `${issue.reporter} · Teaching assistant`;
        app.querySelector('[data-detail-date]').textContent = issue.date;
        app.querySelector('[data-detail-description]').textContent = issue.description;
        app.querySelector('[data-detail-status]').innerHTML = badge(statusNames[issue.status], tones[issue.status]);
        app.querySelector('[data-detail-priority]').innerHTML = badge(`${issue.priority} priority`, issue.priority === 'high' ? 'danger' : issue.priority === 'low' ? 'neutral' : 'warning');
        const form = app.querySelector('[data-comment-form]');
        if (form) form.action = form.dataset.urlTemplate.replace('__ISSUE__', issue.id);
        app.querySelector('.issues-content').classList.add('has-detail');
        renderComments(issue);
    }

    issues.forEach((issue) => {
        const button = document.createElement('button'); button.type = 'button'; button.className = 'issue-card';
        button.setAttribute('role', 'listitem'); button.dataset.issueId = issue.id; button.dataset.status = issue.status; button.dataset.priority = issue.priority;
        button.innerHTML = `<span class="issue-priority-mark issue-priority-mark--${escapeHtml(issue.priority)}" aria-hidden="true"></span><span class="issue-card__body"><strong>${escapeHtml(issue.title)}</strong><span>${escapeHtml(issue.project)} · Reported by you</span><small>${escapeHtml(issue.date)}</small></span><span class="issue-card__meta">${badge(statusNames[issue.status], tones[issue.status])}</span>`;
        button.addEventListener('click', () => selectIssue(issue)); list.append(button);
    });

    function filterIssues() {
        const query = app.querySelector('#issue-search').value.trim().toLowerCase();
        const status = app.querySelector('#status-filter').value; const priority = app.querySelector('#priority-filter').value;
        let visible = 0;
        app.querySelectorAll('.issue-card').forEach((card) => {
            const issue = issues.find((item) => item.id === Number(card.dataset.issueId));
            card.hidden = !((!query || `${issue.title} ${issue.project} ${issue.description}`.toLowerCase().includes(query)) && (status === 'all' || issue.status === status) && (priority === 'all' || issue.priority === priority));
            if (!card.hidden) visible++;
        });
        app.querySelector('[data-empty-state]').hidden = visible !== 0;
        app.querySelector('[data-issue-count]').textContent = `${visible} ${visible === 1 ? 'issue' : 'issues'}`;
    }

    ['#issue-search', '#status-filter', '#priority-filter'].forEach((selector) => app.querySelector(selector).addEventListener('input', filterIssues));
    app.querySelector('.issues-close-detail')?.addEventListener('click', () => app.querySelector('.issues-content').classList.remove('has-detail'));
    app.querySelector('#focus-report').addEventListener('click', () => { app.querySelector('#report-form').scrollIntoView({ behavior: 'smooth', block: 'center' }); app.querySelector('#report-description').focus({ preventScroll: true }); });
    if (active) selectIssue(active);
}
