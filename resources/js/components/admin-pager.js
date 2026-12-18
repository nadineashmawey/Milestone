// Admin lists load every page of their API, then show 25 rows at a time (window.adminLoadAll, window.adminPager).
window.adminLoadAll = async (url) => {
    const rows = [];
    for (let page = 1, last = 1; page <= last; page += 1) {
        const response = await fetch(`${url}${url.includes('?') ? '&' : '?'}page=${page}`, { headers: { Accept: 'application/json' } });
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.message || 'The list could not be loaded.');
        rows.push(...(payload.data || []));
        last = payload.last_page || 1;
    }
    return rows;
};

// const pager = adminPager(tableWrap, draw); pager.slice(rows) gives the rows of the current page and redraws the buttons.
window.adminPager = (after, redraw, size = 25) => {
    const nav = document.createElement('nav');
    nav.className = 'admin-pager';
    nav.setAttribute('aria-label', 'Pages');
    nav.innerHTML = '<button type="button" class="btn secondary" data-page="-1">Previous</button><span role="status"></span><button type="button" class="btn secondary" data-page="1">Next</button>';
    after.after(nav);
    let page = 0;
    nav.querySelectorAll('button').forEach((button) => button.addEventListener('click', () => { page += Number(button.dataset.page); redraw(); }));
    return {
        reset() { page = 0; },
        slice(rows) {
            const pages = Math.max(1, Math.ceil(rows.length / size));
            page = Math.min(Math.max(page, 0), pages - 1);
            nav.hidden = rows.length <= size;
            nav.querySelector('span').textContent = `${page * size + 1}–${Math.min(rows.length, (page + 1) * size)} of ${rows.length}`;
            nav.querySelector('[data-page="-1"]').disabled = page === 0;
            nav.querySelector('[data-page="1"]').disabled = page === pages - 1;
            return rows.slice(page * size, (page + 1) * size);
        },
    };
};
