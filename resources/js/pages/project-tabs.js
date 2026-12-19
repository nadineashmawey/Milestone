// Progressive tabs for the live project page. Forms and data stay on the existing server endpoints.
const project = document.querySelector('[data-project-tabs]');

if (project) {
    const panels = new Map([...project.querySelectorAll('[data-project-panel]')].map((panel) => [panel.id, panel]));
    const tabs = [...project.querySelectorAll('[data-project-tab]')];
    const show = (name) => {
        if (!panels.has(name)) return;
        for (const [id, panel] of panels) panel.hidden = id !== name;
        for (const tab of tabs) {
            const active = tab.dataset.projectTab === name;
            tab.classList.toggle('is-active', active);
            if (active) tab.setAttribute('aria-current', 'location');
            else tab.removeAttribute('aria-current');
        }
    };

    project.addEventListener('click', (event) => {
        const link = event.target.closest('a[href^="#"]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const name = link.hash.slice(1);
        if (!panels.has(name)) return;
        event.preventDefault();
        show(name);
        history.replaceState(null, '', link.hash);
    });
    window.addEventListener('hashchange', () => show(location.hash.slice(1)));
    show(panels.has(location.hash.slice(1)) ? location.hash.slice(1) : (panels.has('board') ? 'board' : 'project-overview'));
}
