// File fields marked data-drop accept dragged files and show what was picked. They stay plain file inputs without this.
const size = (bytes) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

const show = (zone) => {
    const input = zone.querySelector('input[type=file]');
    const name = zone.querySelector('[data-drop-name]');
    name.dataset.empty ??= name.textContent;
    name.textContent = input.files.length ? [...input.files].map((file) => `${file.name} (${size(file.size)})`).join(', ') : name.dataset.empty;
    zone.classList.toggle('has-file', input.files.length > 0);
};

const zoneOf = (event) => event.target.closest?.('[data-drop]');

// Listening on the document also covers fields that are added later, such as the task panel on the board.
document.addEventListener('change', (event) => { if (zoneOf(event)) show(zoneOf(event)); });
document.addEventListener('reset', (event) => setTimeout(() => event.target.querySelectorAll('[data-drop]').forEach(show)));
['dragenter', 'dragover'].forEach((type) => document.addEventListener(type, (event) => {
    const zone = zoneOf(event);
    if (!zone || !event.dataTransfer?.types.includes('Files')) return;
    event.preventDefault();
    zone.classList.add('is-over');
}));
document.addEventListener('dragleave', (event) => {
    const zone = zoneOf(event);
    if (zone && !zone.contains(event.relatedTarget)) zone.classList.remove('is-over');
});
document.addEventListener('drop', (event) => {
    const zone = zoneOf(event);
    if (!zone || !event.dataTransfer?.files.length) return;
    event.preventDefault();
    zone.classList.remove('is-over');
    const input = zone.querySelector('input[type=file]');
    const files = new DataTransfer();
    [...event.dataTransfer.files].slice(0, input.multiple ? undefined : 1).forEach((file) => files.items.add(file));
    input.files = files.files;
    show(zone);
});
