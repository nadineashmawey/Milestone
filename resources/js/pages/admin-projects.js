// Every record comes from the database (admin.api.projects). Titles and names are people's own text, so they are always escaped.
const projects = [];
function escapeHtml(value) { const node = document.createElement('span'); node.textContent = value ?? ''; return node.innerHTML.replace(/"/g, '&quot;'); }
let modeFilter = "all",
    stateFilter = "all",
    retentionFilterValue = "all",
    recordSearch = "",
    deleteIndex = null,
    transferIndex = null,
    pendingProjectAction = null,
    selectedProject = null;
let backendProfessors = [];
async function backendRequest(url, options = {}) {
    const response = await fetch(url, {headers: {"Content-Type": "application/json", "X-CSRF-TOKEN": window.adminCsrf, Accept: "application/json"}, ...options});
    const payload = response.status === 204 ? null : await response.json();
    if (!response.ok) throw new Error(payload?.message || "The action could not be completed.");
    return payload;
}
function dateLabel(value) { return value ? new Date(value).toLocaleDateString("en-US", {month: "short", day: "numeric", year: "numeric"}) : "Not started"; }
function retentionMatches(project) {
    if (retentionFilterValue === "all") return true;
    const deadline = project.retentionUntil ? new Date(project.retentionUntil) : null;
    if (retentionFilterValue === "eligible") return Boolean(project.deleteEligible);
    if (retentionFilterValue === "protected") return deadline && deadline > new Date();
    return deadline && deadline > new Date() && deadline <= new Date(Date.now() + 60 * 86400000);
}
async function loadBackendProjects() {
    try {
        const [page, userPage] = await Promise.all([adminLoadAll(window.adminProjectApi.projects), adminLoadAll(window.adminProjectApi.users)]);
        backendProfessors = userPage.filter((user) => user.role === "Professor");
        transferProfessorElement.innerHTML = '<option value="">Choose a professor</option>' + backendProfessors.map((user) => `<option value="${user.id}">${escapeHtml(user.name)}</option>`).join("");
        const mapped = page.map((project) => ({id: project.id, name: project.title, meta: project.course ? `${project.course.code} · Academic course` : "Independent project", mode: project.type === "independent" ? "Independent" : "Academic", owner: project.professor?.name || project.owner?.name || "No owner", state: project.deleted_at ? "Soft deleted" : project.status.charAt(0).toUpperCase() + project.status.slice(1), completedAt: project.completed_at, retentionUntil: project.retention_until, retentionPolicy: project.type === "independent" ? "Retained indefinitely" : project.retention_until ? "Standard one-year retention" : "Starts after completion", deleteEligible: Boolean(project.deletable)}));
        projects.splice(0, projects.length, ...mapped); render(); renderPicker();
    } catch (error) {
        document.querySelector('#projectsErrorState').hidden = false;
        toast(error.message);
    }
}
const rows = document.querySelector("#projectRows");
const deleteOverlayElement = document.querySelector("#deleteOverlay");
const deleteDialogElement = document.querySelector("#deleteDialog");
const deleteProjectNameElement = document.querySelector("#deleteProjectName");
const deleteReasonElement = document.querySelector("#deleteReason");
const deleteConfirmationElement = document.querySelector("#deleteConfirmation");
const deleteReasonErrorElement = document.querySelector("#deleteReasonError");
const deleteNameErrorElement = document.querySelector("#deleteNameError");
const cancelDeleteButton = document.querySelector("#cancelDelete");
const confirmDeleteButton = document.querySelector("#confirmDelete");
function tone(value) {
    return value === "Active"
        ? "success"
        : value === "Draft"
          ? "info"
          : value === "Completed"
            ? "review"
            : "";
}
function toast(message) {
    projectToastMessage.textContent = message;
    projectToast.hidden = false;
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => (projectToast.hidden = true), 3000);
}
const pager = adminPager(document.querySelector("#projectRecordsCard .table-wrap"), () => render());
function render() {
    const matching = projects
        .map((project, index) => ({ project, index }))
        .filter(
            ({ project }) =>
                (modeFilter === "all" ||
                    project.mode.toLowerCase() === modeFilter) &&
                (stateFilter === "all" ||
                    project.state.toLowerCase().replace(/\s/g, "") ===
                        stateFilter) && retentionMatches(project) && `${project.name} ${project.meta} ${project.owner}`.toLowerCase().includes(recordSearch),
        );
    const visible = pager.slice(matching);
    function actions(project, index) {
        const transfer = project.mode === "Academic" ? `<button data-transfer="${index}">Transfer</button>` : "";
        if (project.state === "Soft deleted")
            return `<button data-archive="${index}">Restore</button>` + (project.deleteEligible ? `<button class="delete" data-delete="${index}">Delete permanently</button><small class="eligibility-note">Separate confirmation required</small>` : `<small class="eligibility-note">Records are kept, so it can’t be deleted permanently</small>`);
        const remove = project.deleteEligible ? `<button class="delete" data-delete="${index}">Soft delete</button>` : "";
        if (project.state === "Draft") return remove || `<small class="eligibility-note">Has academic records</small>`;
        const note = `<small class="eligibility-note">${project.mode === "Independent" ? "Independent projects are kept indefinitely" : project.deleteEligible ? "Retention has ended" : "Kept until its retention ends"}</small>`;
        return `${transfer}<button data-archive="${index}">${project.state === "Archived" ? "Restore" : "Archive"}</button>${remove}${note}`;
    }
    rows.innerHTML = visible
        .map(
            ({ project, index }) =>
                `<tr><td><span class="project-title">${escapeHtml(project.name)}</span><span class="project-meta">${escapeHtml(project.meta)}</span></td><td><span class="badge ${project.mode === "Independent" ? "success" : "info"}">● ${project.mode}</span></td><td>${escapeHtml(project.owner)}</td><td><span class="badge ${tone(project.state)}">● ${project.state}</span></td><td><div class="project-actions">${actions(project, index)}</div></td></tr>`,
        )
        .join("");
    [...rows.rows].forEach((row, rowIndex) => {
        const project = visible[rowIndex].project;
        const cell = row.insertCell(4);
        cell.innerHTML = `<strong>${project.retentionPolicy || "Not configured"}</strong><span class="project-meta">Completed: ${dateLabel(project.completedAt)}<br>Retain until: ${dateLabel(project.retentionUntil)}</span>`;
    });
    projectEmpty.hidden = visible.length > 0;
    document.querySelectorAll("[data-archive]").forEach(
        (button) =>
            (button.onclick = () => openProjectAction(Number(button.dataset.archive))),
    );
    document.querySelectorAll("[data-transfer]").forEach(
        (button) =>
            (button.onclick = () => openTransfer(Number(button.dataset.transfer))),
    );
    document
        .querySelectorAll("[data-delete]")
        .forEach(
            (button) =>
                (button.onclick = () =>
                    openDelete(Number(button.dataset.delete))),
        );
}
document.querySelectorAll("[data-project-select]").forEach((select) => {
    const trigger = select.querySelector(".select-trigger"),
        menu = select.querySelector(".select-menu");
    trigger.onclick = () => (menu.hidden = !menu.hidden);
    menu.querySelectorAll("button").forEach(
        (option) =>
            (option.onclick = () => {
                trigger.querySelector("span").textContent = option.textContent;
                menu.hidden = true;
                if (select.dataset.projectSelect === "mode")
                    modeFilter = option.dataset.value;
                else stateFilter = option.dataset.value;
                pager.reset();
                render();
            }),
    );
});
document.querySelector("#projectRecordSearch").addEventListener("input", (event) => { recordSearch = event.target.value.trim().toLowerCase(); pager.reset(); render(); });
document.querySelector("#retentionFilter").addEventListener("change", (event) => { retentionFilterValue = event.target.value; pager.reset(); render(); });
const actionOverlayElement = document.querySelector("#actionOverlay");
const actionDialogElement = document.querySelector("#actionDialog");
function openProjectAction(index) {
    const project = projects[index];
    const restoring = ["Archived", "Soft deleted"].includes(project.state);
    pendingProjectAction = { index, action: restoring ? "restore" : "archive" };
    document.querySelector("#actionDialogTitle").textContent = restoring
        ? "Restore project?"
        : "Archive project?";
    document.querySelector("#actionDialogMessage").textContent = restoring
        ? `${project.name} will return to the active project records.`
        : `${project.name} will be moved out of active project records.`;
    document.querySelector("#actionDialogNotice").textContent = restoring
        ? "Restoring makes the record available again. Existing history remains unchanged."
        : "Archiving preserves tasks, files, submissions, grades, and team history. The project can be restored later.";
    document.querySelector("#actionDialogIcon").textContent = restoring ? "↻" : "▣";
    document.querySelector("#confirmProjectAction").textContent = restoring
        ? "Confirm restore"
        : "Confirm archive";
    actionOverlayElement.hidden = false;
    actionDialogElement.hidden = false;
    document.querySelector("#cancelProjectAction").focus();
}
function closeProjectAction() {
    actionOverlayElement.hidden = true;
    actionDialogElement.hidden = true;
    pendingProjectAction = null;
}
document.querySelector("#cancelProjectAction").addEventListener("click", closeProjectAction);
actionOverlayElement.addEventListener("click", closeProjectAction);
document.querySelector("#confirmProjectAction").addEventListener("click", async () => {
    if (!pendingProjectAction) return;
    const { index, action } = pendingProjectAction;
    const project = projects[index];
    try { if (project.id) await backendRequest(`${window.adminProjectApi.base}/${project.id}/${action}`, {method: "POST", body: JSON.stringify({confirmed: true})}); }
    catch (error) { toast(error.message); return; }
    closeProjectAction();
    await loadBackendProjects();
    toast(`${project.name} was ${action === "restore" ? "restored" : "archived"}.`);
});
const transferOverlayElement = document.querySelector("#transferOverlay");
const transferDialogElement = document.querySelector("#transferDialog");
const transferProfessorElement = document.querySelector("#transferProfessor");
const transferReasonElement = document.querySelector("#transferReason");
function openTransfer(index) {
    transferIndex = index;
    const project = projects[index];
    document.querySelector("#transferProjectName").textContent = project.name;
    document.querySelector("#transferCurrentOwner").textContent = project.owner;
    transferProfessorElement.value = "";
    transferReasonElement.value = "";
    transferProfessorElement.classList.remove("invalid");
    transferReasonElement.classList.remove("invalid");
    document.querySelector("#transferProfessorError").hidden = true;
    document.querySelector("#transferReasonError").hidden = true;
    transferOverlayElement.hidden = false;
    transferDialogElement.hidden = false;
    transferProfessorElement.focus();
}
function closeTransfer() {
    transferOverlayElement.hidden = true;
    transferDialogElement.hidden = true;
    transferIndex = null;
}
document.querySelector("#cancelTransfer").addEventListener("click", closeTransfer);
transferOverlayElement.addEventListener("click", closeTransfer);
document.querySelector("#confirmTransfer").addEventListener("click", async () => {
    const professorError = document.querySelector("#transferProfessorError");
    const reasonError = document.querySelector("#transferReasonError");
    const missingProfessor = !transferProfessorElement.value;
    const missingReason = !transferReasonElement.value;
    professorError.textContent = "Choose the new professor.";
    reasonError.textContent = "Choose a transfer reason.";
    professorError.hidden = !missingProfessor;
    reasonError.hidden = !missingReason;
    transferProfessorElement.classList.toggle("invalid", missingProfessor);
    transferReasonElement.classList.toggle("invalid", missingReason);
    if (missingProfessor || missingReason || transferIndex === null) {
        (missingProfessor ? transferProfessorElement : transferReasonElement).focus();
        return;
    }
    const project = projects[transferIndex];
    const previousOwner = project.owner;
    const professor = backendProfessors.find((item) => String(item.id) === transferProfessorElement.value);
    try { if (project.id) { if (!professor) throw new Error("Choose an available professor."); await backendRequest(`${window.adminProjectApi.base}/${project.id}/transfer`, {method: "POST", body: JSON.stringify({professor_id: professor.id, reason: transferReasonElement.value})}); } }
    catch (error) { toast(error.message); return; }
    project.owner = professor.name;
    closeTransfer();
    render();
    renderPicker();
    toast(`${project.name} transferred from ${previousOwner} to ${project.owner}.`);
});
transferProfessorElement.addEventListener("change", () => {
    document.querySelector("#transferProfessorError").hidden = Boolean(transferProfessorElement.value);
    transferProfessorElement.classList.remove("invalid");
});
transferReasonElement.addEventListener("change", () => {
    document.querySelector("#transferReasonError").hidden = Boolean(transferReasonElement.value);
    transferReasonElement.classList.remove("invalid");
});
document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && !transferDialogElement.hidden) closeTransfer();
    if (event.key === "Escape" && !actionDialogElement.hidden) closeProjectAction();
});
function openDelete(index) {
    if (!projects[index].deleteEligible) return;
    deleteIndex = index;
    deleteProjectNameElement.textContent = projects[index].name;
    deleteReasonElement.value = "";
    deleteConfirmationElement.value = "";
    confirmDeleteButton.disabled = true;
    deleteReasonErrorElement.hidden = deleteNameErrorElement.hidden = true;
    deleteOverlayElement.hidden = false;
    deleteDialogElement.hidden = false;
}
function closeDelete() {
    deleteOverlayElement.hidden = true;
    deleteDialogElement.hidden = true;
    deleteIndex = null;
}
function validateDelete() {
    if (deleteIndex === null) return;
    const expected = projects[deleteIndex].name;
    const hasText = deleteConfirmationElement.value.trim() === expected;
    confirmDeleteButton.disabled = !hasText;
    deleteNameErrorElement.textContent = `Type “${expected}” exactly to confirm.`;
    deleteNameErrorElement.hidden =
        hasText || deleteConfirmationElement.value.length === 0;
    deleteReasonErrorElement.hidden = true;
}
deleteReasonElement.addEventListener("change", validateDelete);
deleteConfirmationElement.addEventListener("input", validateDelete);
cancelDeleteButton.addEventListener("click", closeDelete);
deleteOverlayElement.addEventListener("click", closeDelete);
confirmDeleteButton.addEventListener("click", async () => {
    if (deleteIndex === null || confirmDeleteButton.disabled) return;
    if (!deleteReasonElement.value) {
        deleteReasonErrorElement.textContent = "Select a reason for deletion.";
        deleteReasonErrorElement.hidden = false;
        return;
    }
    const project = projects[deleteIndex];
    const name = project.name;
    const permanent = project.state === "Soft deleted";
    try { if (project.id) await backendRequest(`${window.adminProjectApi.base}/${project.id}`, {method: "DELETE", body: JSON.stringify({confirmed: true, reason: deleteReasonElement.value})}); }
    catch (error) { toast(error.message); return; }
    if (permanent) projects.splice(deleteIndex, 1);
    else project.state = "Soft deleted";
    closeDelete();
    render();
    renderPicker();
    toast(permanent ? `${name} was permanently deleted.` : `${name} was soft-deleted. Historical records remain retained.`);
});
document.querySelector("#closeProjectToast").addEventListener("click", () => {
    document.querySelector("#projectToast").hidden = true;
});
function renderPicker(query = "") {
    const search = query.toLowerCase();
    projectPicker.innerHTML = projects
        .map((project, index) => ({ project, index }))
        .filter(({ project }) =>
            `${project.name} ${project.meta} ${project.owner}`
                .toLowerCase()
                .includes(search),
        )
        .map(
            ({ project, index }) =>
                `<button type="button" class="picker-item${selectedProject === project.id ? " selected" : ""}" data-pick="${index}"><span><strong>${escapeHtml(project.name)}</strong><br><small>${escapeHtml(project.meta)} · ${escapeHtml(project.owner)}</small></span><span class="badge ${project.mode === "Independent" ? "success" : "info"}">● ${project.mode}</span></button>`,
        )
        .join("");
    document.querySelectorAll("[data-pick]").forEach(
        (button) =>
            (button.onclick = () => {
                selectedProject = projects[button.dataset.pick].id;
                renderPicker(projectSearch.value);
                supportProjectError.hidden = true;
            }),
    );
}
openSupport.onclick = () => {
    projectList.hidden = true;
    supportScreen.hidden = false;
    renderPicker();
    window.scrollTo(0, 0);
};
backProjects.onclick = () => {
    supportScreen.hidden = true;
    projectList.hidden = false;
    window.scrollTo(0, 0);
};
projectSearch.oninput = () => renderPicker(projectSearch.value);
supportForm.onsubmit = async (event) => {
    event.preventDefault();
    const reason = supportReason.value,
        details = supportDetails.value.trim();
    supportProjectError.textContent = "Select a project.";
    supportReasonError.textContent = "Choose a support reason.";
    supportDetailsError.textContent = "Enter at least 10 characters.";
    supportProjectError.hidden = !!selectedProject;
    supportReasonError.hidden = !!reason;
    supportDetailsError.hidden = details.length >= 10;
    if (!selectedProject || !reason || details.length < 10) return;
    try {
        const session = await backendRequest(`${window.adminProjectApi.base}/${selectedProject}/support`, {method: "POST", body: JSON.stringify({reason, details})});
        window.location.assign(session.url);
    } catch (error) { toast(error.message); return; }
    supportForm.reset();
    selectedProject = null;
    renderPicker();
};
render();
loadBackendProjects();
const projectPageParams = new URLSearchParams(location.search);
if (projectPageParams.has("search")) {
    const search = document.querySelector("#projectRecordSearch");
    search.value = projectPageParams.get("search");
    recordSearch = search.value.trim().toLowerCase();
    render();
}
if (projectPageParams.get("retention") === "expiring") { retentionFilterValue = "expiring"; retentionFilter.value = "expiring"; render(); }
if (projectPageParams.get("state") === "empty") {
    document.querySelector("#projectRecordsCard").hidden = true;
    document.querySelector("#projectsEmptyState").hidden = false;
} else if (projectPageParams.get("state") === "error") {
    document.querySelector("#projectRecordsCard").hidden = true;
    document.querySelector("#projectsErrorState").hidden = false;
}
async function loadSupportHistory() {
    try {
        const sessions = await backendRequest(window.adminProjectApi.support);
        supportEmpty.hidden = sessions.length > 0;
        supportSessions.hidden = sessions.length === 0;
        supportSessions.innerHTML = sessions.map((item) => `<article class="support-session"><strong>${escapeHtml(item.project)}</strong><p>${escapeHtml(item.reason)}</p><small>${escapeHtml(item.admin)} · ${escapeHtml(item.started)} · ${item.open ? "Open" : "Ended"}</small>${item.url ? ` <a href="${escapeHtml(item.url)}">Go back to it</a>` : ""}</article>`).join("");
    } catch { /* The form still works without the history. */ }
}
loadSupportHistory();
