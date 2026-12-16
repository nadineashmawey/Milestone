const q = (selector) => document.querySelector(selector);
const qa = (selector) => [...document.querySelectorAll(selector)];
const form = q('#announcementForm');

function screen(compose) {
    q('#list').hidden = compose;
    q('#compose').hidden = !compose;
}

function audiences() {
    const checked = qa('.audience:checked');
    const count = checked.reduce((total, input) => total + Number(input.dataset.count), 0);
    q('#recipientCount').textContent = count;
    q('#previewCount').textContent = count;
    q('#previewAudience').textContent = checked.map((input) => input.value).join(', ') || 'No audience selected';
}

function addHistory(record) {
    const row = document.createElement('tr');
    const values = [record.title, record.audiences.join(', '), record.channels.join(', '), new Date(record.sent_time).toLocaleString()];
    values.forEach((value) => { const cell = document.createElement('td'); cell.textContent = value; row.append(cell); });
    const status = document.createElement('td');
    const badge = document.createElement('span');
    badge.className = `badge ${record.status === 'Scheduled' ? 'warning' : 'success'}`;
    badge.textContent = record.status;
    status.append(badge);
    row.append(status);
    q('#historyBody').prepend(row);
    q('#empty').hidden = true;
    q('#historyTable').hidden = false;
}

(window.initialAnnouncements || []).slice().reverse().forEach(addHistory);
q('#newAnnouncement').onclick = () => screen(true);
q('#backList').onclick = q('#cancelCompose').onclick = () => screen(false);
qa('.audience').forEach((input) => (input.onchange = audiences));
qa('[name="delivery"]').forEach((input) => (input.onchange = () => {
    const scheduled = q('[name="delivery"]:checked').value === 'schedule';
    q('#scheduleField').hidden = !scheduled;
    q('#sendButton').textContent = scheduled ? 'Schedule' : 'Send';
}));
q('#title').oninput = () => { q('#titleCount').textContent = q('#title').value.length; q('#previewTitle').textContent = q('#title').value || 'Your title'; };
q('#message').oninput = () => { q('#messageCount').textContent = q('#message').value.length; q('#previewMessage').textContent = q('#message').value || 'Your message will appear here.'; };

form.onsubmit = (event) => {
    event.preventDefault();
    const checks = [[q('#title'), q('#titleError'), 'Enter an announcement title.'], [q('#message'), q('#messageError'), 'Enter an announcement message.']];
    let valid = true;
    checks.forEach(([field, error, message]) => { const bad = !field.value.trim(); error.textContent = message; error.hidden = !bad; field.classList.toggle('invalid', bad); valid = valid && !bad; });
    const audienceCount = qa('.audience:checked').length;
    const channelCount = qa('.channel:checked').length;
    q('#audienceError').textContent = 'Choose at least one audience.';
    q('#audienceError').hidden = Boolean(audienceCount);
    q('#channelError').textContent = 'Choose at least one channel.';
    q('#channelError').hidden = Boolean(channelCount);
    valid = valid && Boolean(audienceCount && channelCount);
    const scheduled = q('[name="delivery"]:checked').value === 'schedule';
    if (scheduled) {
        const bad = !q('#scheduleTime').value || new Date(q('#scheduleTime').value) <= new Date();
        q('#scheduleError').textContent = 'Choose a future date and time.';
        q('#scheduleError').hidden = !bad;
        valid = valid && !bad;
    }
    if (!valid) return;
    q('#confirmCopy').textContent = `${q('#sendButton').textContent} “${q('#title').value}” for ${q('#recipientCount').textContent} recipients?`;
    q('#confirmDialog').hidden = q('#confirmOverlay').hidden = false;
    q('#confirmSend').focus();
};

function closeConfirm() {
    q('#confirmDialog').hidden = q('#confirmOverlay').hidden = true;
}

q('#confirmCancel').onclick = q('#confirmOverlay').onclick = closeConfirm;
q('#confirmSend').onclick = async () => {
    q('#confirmSend').disabled = true;
    const payload = {
        title: q('#title').value.trim(), message: q('#message').value.trim(),
        audiences: qa('.audience:checked').map((input) => input.value), channels: qa('.channel:checked').map((input) => input.value),
        delivery: q('[name="delivery"]:checked').value, schedule_time: q('#scheduleTime').value || null,
        recipient_count: Number(q('#recipientCount').textContent),
    };
    try {
        const response = await fetch(window.announcementStoreUrl, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': window.announcementCsrf}, body: JSON.stringify(payload)});
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'Announcement could not be saved.');
        addHistory(result.announcement);
        form.reset();
        q('#title').dispatchEvent(new Event('input'));
        q('#message').dispatchEvent(new Event('input'));
        audiences();
        q('#scheduleField').hidden = true;
        closeConfirm();
        screen(false);
        q('#announcementToast strong').textContent = result.announcement.channels.includes('Email') ? 'Saved — email simulated' : 'Saved';
        q('#announcementToast p').textContent = result.message;
        q('#announcementToast').hidden = false;
        setTimeout(() => (q('#announcementToast').hidden = true), 4200);
    } catch (error) {
        q('#confirmCopy').textContent = error.message;
    } finally {
        q('#confirmSend').disabled = false;
    }
};
q('#announcementToast button').onclick = () => (q('#announcementToast').hidden = true);
audiences();
