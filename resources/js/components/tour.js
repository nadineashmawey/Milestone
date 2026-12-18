// The welcome tour: a modal dialog whose spotlight moves over the part of the page each step is about.
function initTour() {
    const tour = document.querySelector('[data-as-tour]');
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
        next.textContent = index === steps.length - 1 ? next.dataset.last : next.dataset.next;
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

initTour();
