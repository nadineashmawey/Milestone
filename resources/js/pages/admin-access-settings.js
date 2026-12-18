(() => {
    const api = window.adminAccessApi;
    if (!api) return;
    const csrf = window.adminCsrf;
    const headers = {'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json'};
    const domainList = document.querySelector('#domainList');
    const conflictList = document.querySelector('#rosterReviewList');
    let users = [];

    async function request(url, options = {}) {
        const response = await fetch(url, {headers, ...options});
        const payload = response.status === 204 ? null : await response.json();
        if (!response.ok) throw new Error(payload?.message || Object.values(payload?.errors || {})[0]?.[0] || 'The request could not be completed.');
        return payload;
    }
    const status = (id, message, error = false) => { const node = document.querySelector(id); node.textContent = message; node.style.color = error ? 'var(--color-danger-text)' : ''; };

    const esc = (value) => { const node = document.createElement('span'); node.textContent = value ?? ''; return node.innerHTML.replace(/"/g, '&quot;'); };

    async function loadDomains() {
        try {
            const domains = await request(api.domains);
            window.adminApprovedDomains = domains.filter((item) => item.is_active).map((item) => item.domain);
            document.querySelector('#activeDomainCount').textContent = `${window.adminApprovedDomains.length} active`;
            domainList.innerHTML = domains.map((item) => `<div class="domain-row"><span><strong>${esc(item.domain)}</strong><br><small>${item.is_active ? 'Accepted for accounts and imports' : 'Disabled'}</small></span><button type="button" data-toggle-domain="${item.id}" data-active="${item.is_active}">${item.is_active ? 'Disable' : 'Enable'}</button><button type="button" class="remove-domain" data-remove-domain="${item.id}" data-name="${esc(item.domain)}">Remove</button></div>`).join('');
            domainList.querySelectorAll('[data-toggle-domain]').forEach((button) => button.onclick = async () => {
                try { await request(`${api.domains}/${button.dataset.toggleDomain}`, {method: 'PATCH', body: JSON.stringify({is_active: button.dataset.active !== 'true'})}); status('#domainStatus', 'Domain status updated.'); await loadDomains(); }
                catch (error) { status('#domainStatus', error.message, true); }
            });
            domainList.querySelectorAll('[data-remove-domain]').forEach((button) => button.onclick = async () => {
                if (!await window.dashboardConfirm({title: `Remove ${button.dataset.name}?`, message: 'Existing accounts will remain, but new accounts and CSV imports using this domain will be rejected.', confirmLabel: 'Remove domain', danger: true})) return;
                try { await request(`${api.domains}/${button.dataset.removeDomain}`, {method: 'DELETE'}); status('#domainStatus', 'Domain removed.'); await loadDomains(); }
                catch (error) { status('#domainStatus', error.message, true); }
            });
        } catch (error) { domainList.innerHTML = `<p class="error">${esc(error.message)}</p>`; }
    }

    document.querySelector('#domainForm').onsubmit = async (event) => {
        event.preventDefault();
        const input = document.querySelector('#domainInput');
        const errorNode = document.querySelector('#domainError');
        const domain = input.value.trim().toLowerCase().replace(/^@/, '');
        const message = !/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/.test(domain) ? 'Enter a valid domain such as miuegypt.edu.eg.' : '';
        errorNode.textContent = message; errorNode.hidden = !message;
        if (message) return;
        try { await request(api.domains, {method: 'POST', body: JSON.stringify({domain})}); input.value = ''; status('#domainStatus', `${domain} was added.`); await loadDomains(); }
        catch (error) { errorNode.textContent = error.message; errorNode.hidden = false; }
    };

    async function loadConflicts() {
        try {
            const [conflicts, userResponse] = await Promise.all([request(api.conflicts), adminLoadAll(api.users)]);
            users = userResponse;
            const rows = conflicts.data || [];
            document.querySelector('#rosterConflictCount').textContent = `${rows.length} open`;
            document.querySelector('#rosterReviewEmpty').hidden = rows.length > 0;
            conflictList.hidden = rows.length === 0;
            conflictList.innerHTML = rows.map((row) => `<article class="roster-review-row" data-conflict="${row.id}"><header><strong>${esc(row.payload.full_name || 'Unnamed record')}</strong><span class="badge warning">Conflict</span></header><p>${esc(row.reason)}</p><div class="roster-review-fields"><label>Email<input class="control" data-conflict-email value="${esc(row.payload.email)}"></label><label>Student ID<input class="control" data-conflict-student value="${esc(row.payload.student_id)}"></label></div><div class="roster-review-actions"><button type="button" data-approve-conflict>Approve as new</button><select class="control" data-match-user aria-label="Existing user to match"><option value="">Match existing user…</option>${users.map((user) => `<option value="${user.id}">${esc(user.name)} — ${esc(user.email)}</option>`).join('')}</select><button type="button" data-match-conflict>Match</button><button type="button" class="reject-conflict" data-reject-conflict>Reject</button></div></article>`).join('');
            conflictList.querySelectorAll('[data-conflict]').forEach((card) => {
                const resolve = async (resolution, extra = {}) => {
                    if (!await window.dashboardConfirm({title: `Confirm ${resolution}?`, message: 'This decision updates the roster review queue and will be recorded in the audit log.', confirmLabel: 'Confirm decision', danger: resolution === 'rejected'})) return;
                    try { await request(`${api.conflictBase}/${card.dataset.conflict}`, {method: 'PATCH', body: JSON.stringify({resolution, ...extra})}); status('#rosterStatus', `Roster conflict ${resolution}.`); await loadConflicts(); }
                    catch (error) { status('#rosterStatus', error.message, true); }
                };
                card.querySelector('[data-approve-conflict]').onclick = () => resolve('approved', {email: card.querySelector('[data-conflict-email]').value.trim(), student_id: card.querySelector('[data-conflict-student]').value.trim() || null});
                card.querySelector('[data-match-conflict]').onclick = () => { const id = card.querySelector('[data-match-user]').value; if (id) resolve('matched', {match_user_id: Number(id)}); else status('#rosterStatus', 'Choose an existing user to match.', true); };
                card.querySelector('[data-reject-conflict]').onclick = () => resolve('rejected');
            });
        } catch (error) { conflictList.innerHTML = `<p class="error">${esc(error.message)}</p>`; }
    }
    loadDomains();
    loadConflicts();
})();
