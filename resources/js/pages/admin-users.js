const users = [];
const body = document.querySelector("#usersBody");
const toast = document.querySelector("#toast");
const toastMessage = document.querySelector("#toastMessage");
function escapeHtml(value) { const node = document.createElement('span'); node.textContent = value ?? ''; return node.innerHTML.replace(/"/g, '&quot;'); }
let filter = "all";
let statusFilter = "all";
let searchTerm = "";
let pendingDeactivationIndex = null;
let pendingStatusAction = null;
let statusDialogTrigger = null;

async function restoreUsers() {
    try {
        const records = (await adminLoadAll(window.adminAccessApi.users)).map((record) => ({
            id: record.id,
            initials: String(record.name).trim().split(/\s+/).slice(0,2).map((part)=>part[0]).join("").toUpperCase(),
            name: record.name,
            email: record.email,
            role: record.role,
            status: record.deleted_at ? "Soft deleted" : record.status === "deactivated" ? "Deactivated" : "Active",
            active: record.updated_at ? new Date(record.updated_at).toLocaleDateString() : "",
            protected: Boolean(record.protected),
        }));
        users.splice(0, users.length, ...records); draw();
    } catch (error) {
        document.querySelector("#usersToolbar").hidden = true;
        document.querySelector("#usersTableWrap").hidden = true;
        document.querySelector("#usersEmptyState").hidden = true;
        document.querySelector("#usersErrorState").hidden = false;
        showToast(error.message);
    }
}

function visibleUsers() {
    return users
        .map((user, index) => ({ user, index }))
        .filter(
            ({ user }) =>
                (filter === "all" || user.role.toLowerCase() === filter) &&
                (statusFilter === "all" || user.status.toLowerCase() === statusFilter) &&
                (`${user.name} ${user.email}`.toLowerCase().includes(searchTerm)),
        );
}
function showToast(message) {
    toastMessage.textContent = message;
    toast.hidden = false;
    clearTimeout(showToast.timer);
    showToast.timer = setTimeout(() => {
        toast.hidden = true;
    }, 3000);
}
function selectedIndexes() {
    return [...document.querySelectorAll(".user-check:checked")].map((box) =>
        Number(box.value),
    );
}
function updateSelection() {
    const count = selectedIndexes().length;
    document.querySelector("#selectionCount").textContent = `${count} selected`;
    document.querySelector("#assignProfessor").disabled = count === 0;
    document.querySelector("#assignTa").disabled = count === 0;
}
const pager = adminPager(document.querySelector("#usersTableWrap"), () => draw());
function draw() {
    const visible = pager.slice(visibleUsers());
    body.innerHTML = visible
        .map(
            ({ user, index }) => `<tr data-user-index="${index}">
    <td><input type="checkbox" class="user-check" value="${index}" aria-label="Select ${escapeHtml(user.name)}"></td>
    <td><div class="person"><span class="avatar">${escapeHtml(user.initials)}</span><div><strong>${escapeHtml(user.name)}</strong><span>${escapeHtml(user.email)}</span></div></div></td>
    <td><span class="badge info">${escapeHtml(user.role)}</span></td>
    <td><span class="badge ${user.status === "Active" ? "success" : "warning"}">${user.status}</span></td>
    <td>${user.active}</td>
    <td><div class="user-actions"><button type="button" class="row-action" data-toggle-status="${index}" ${user.status === "Soft deleted" ? "disabled" : ""}>${user.status === "Deactivated" ? "Activate" : user.status === "Soft deleted" ? "Soft deleted" : "Deactivate"}</button>${user.status === "Deactivated" ? `<button type="button" class="row-action danger-link" data-soft-delete="${index}">Soft delete</button>` : ""}${user.status === "Soft deleted" ? (user.protected ? `<button type="button" class="row-action" disabled title="Protected academic records must be retained">Deletion unavailable</button>` : `<button type="button" class="row-action danger-link" data-permanent-delete="${index}">Delete permanently</button>`) : ""}</div></td>
  </tr>`,
        )
        .join("");
    document.querySelector("#usersTableWrap").hidden = visible.length === 0;
    document.querySelector("#usersEmptyState").hidden = visible.length !== 0;
    document
        .querySelectorAll(".user-check")
        .forEach((box) => box.addEventListener("change", updateSelection));
    document
        .querySelectorAll("[data-toggle-status]")
        .forEach((button) =>
            button.addEventListener("click", () =>
                toggleStatus(Number(button.dataset.toggleStatus)),
            ),
        );
    document.querySelectorAll("[data-soft-delete]").forEach((button) => button.addEventListener("click", () => {
        const index = Number(button.dataset.softDelete);
        openDeactivateDialog(index, "soft-delete");
    }));
    document.querySelectorAll("[data-permanent-delete]").forEach((button) => button.addEventListener("click", () => {
        const index = Number(button.dataset.permanentDelete);
        if (!users[index].protected) openDeactivateDialog(index, "permanent-delete");
    }));
    updateSelection();
}
async function assignRole(role) {
    const selected = selectedIndexes();
    if (!selected.length) return;
    const eligible = selected.filter((index) => users[index].role === "Student" && !["Deactivated", "Soft deleted"].includes(users[index].status));
    const excluded = selected.length - eligible.length;
    if (!eligible.length) { showToast("No selected accounts are eligible. Choose active Student accounts."); return; }
    try { await Promise.all(eligible.map((index) => fetch(`${window.adminAccessApi.users}/${users[index].id}`, {method:"PATCH",headers:{"Content-Type":"application/json","X-CSRF-TOKEN":window.adminCsrf,Accept:"application/json"},body:JSON.stringify({role})}).then(async(response)=>{if(!response.ok)throw new Error((await response.json()).message||"Role update failed.");}))); }
    catch(error){ showToast(error.message); return; }
    eligible.forEach((index) => {
        users[index].role = role;
    });
    draw();
    showToast(
        `${eligible.length} user${eligible.length === 1 ? "" : "s"} assigned the ${role} role.${excluded ? ` ${excluded} ineligible account${excluded === 1 ? " was" : "s were"} excluded.` : ""}`,
    );
}
function toggleStatus(index) {
    const user = users[index];
    const activating = user.status === "Deactivated";
    openDeactivateDialog(index, activating);
}

const deactivateDialog = document.querySelector("#deactivateDialog");
const deactivateOverlay = document.querySelector("#deactivateOverlay");
function openDeactivateDialog(index, action) {
    statusDialogTrigger = document.activeElement;
    pendingDeactivationIndex = index;
    const activating = action === true || action === "activate";
    pendingStatusAction = typeof action === "string" ? action : (activating ? "activate" : "deactivate");
    const user = users[index];
    const title = document.querySelector("#deactivateTitle");
    const message = document.querySelector("#statusDialogMessage");
    const notice = document.querySelector("#statusDialogNotice");
    const icon = document.querySelector("#statusDialogIcon");
    const confirmButton = document.querySelector("#confirmDeactivate");
    const softDeleting = pendingStatusAction === "soft-delete";
    const permanentDeleting = pendingStatusAction === "permanent-delete";
    title.textContent = activating ? "Activate account?" : permanentDeleting ? "Permanently delete account?" : softDeleting ? "Soft-delete account?" : "Deactivate account?";
    message.innerHTML = activating
        ? `<strong>${escapeHtml(user.name)}</strong> will be able to sign in and access the workspace again.`
        : permanentDeleting ? `<strong>${escapeHtml(user.name)}</strong> will be removed for good. This cannot be undone.`
        : softDeleting ? `<strong>${escapeHtml(user.name)}</strong> will move to Soft deleted while retained history remains available.`
        : `<strong>${escapeHtml(user.name)}</strong> will no longer be able to sign in or access the workspace.`;
    notice.textContent = activating
        ? "The user’s existing role and retained historical records will be restored without creating a new account."
        : permanentDeleting ? "Permanent deletion is available only because this account has no protected academic records."
        : "Historical project records, submissions, activity, and role history will remain available.";
    icon.textContent = activating ? "✓" : "!";
    icon.classList.toggle("activation", activating);
    confirmButton.textContent = activating ? "Confirm activation" : permanentDeleting ? "Delete permanently" : softDeleting ? "Confirm soft deletion" : "Confirm deactivation";
    confirmButton.classList.toggle("danger-button", !activating);
    confirmButton.classList.toggle("success-button", activating);
    deactivateDialog.hidden = false;
    deactivateOverlay.hidden = false;
    document.querySelector("#cancelDeactivate").focus();
}
function closeDeactivateDialog() {
    deactivateDialog.hidden = true;
    deactivateOverlay.hidden = true;
    pendingDeactivationIndex = null;
    pendingStatusAction = null;
    statusDialogTrigger?.focus();
    statusDialogTrigger = null;
}
document.querySelector("#cancelDeactivate").addEventListener("click", closeDeactivateDialog);
deactivateOverlay.addEventListener("click", closeDeactivateDialog);
document.querySelector("#confirmDeactivate").addEventListener("click", async () => {
    if (pendingDeactivationIndex === null) return;
    const user = users[pendingDeactivationIndex];
    const action = pendingStatusAction;
    const activating = action === "activate";
    const before = user.status;
    try {
        const base = `${window.adminAccessApi.users}/${user.id}`;
        const response = action === "activate"
            ? await fetch(`${base}/activate`, {method:"POST",headers:{"X-CSRF-TOKEN":window.adminCsrf,Accept:"application/json"}})
            : action === "deactivate"
                ? await fetch(`${base}/deactivate`, {method:"POST",headers:{"X-CSRF-TOKEN":window.adminCsrf,Accept:"application/json"}})
                : await fetch(base, {method:"DELETE",headers:{"Content-Type":"application/json","X-CSRF-TOKEN":window.adminCsrf,Accept:"application/json"},body:JSON.stringify({confirmed:true})});
        if (!response.ok) { const payload=await response.json(); throw new Error(payload.message||"The account change could not be saved."); }
    } catch(error) { showToast(error.message); return; }
    if (action === "permanent-delete") {
        const name = user.name;
        users.splice(pendingDeactivationIndex, 1);
        closeDeactivateDialog(); draw();
        showToast(`${name} was permanently deleted.`); return;
    }
    closeDeactivateDialog();
    await restoreUsers();
    showToast(
        activating
            ? `${user.name} was activated and can access the workspace again.`
            : action === "soft-delete" ? `${user.name} was soft-deleted. Historical records were retained.` : `${user.name} was deactivated. Historical records were retained.`,
    );
});
document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && !deactivateDialog.hidden) closeDeactivateDialog();
});

document
    .querySelector("#assignProfessor")
    .addEventListener("click", () => assignRole("Professor"));
document
    .querySelector("#assignTa")
    .addEventListener("click", () => assignRole("TA"));
document.querySelector("#closeToast").addEventListener("click", () => {
    toast.hidden = true;
});
document.querySelectorAll("[data-tab]").forEach((button) =>
    button.addEventListener("click", () => {
        document
            .querySelectorAll("[data-tab]")
            .forEach((tab) =>
                tab.setAttribute("aria-selected", String(tab === button)),
            );
        document.querySelectorAll("[data-panel]").forEach((panel) => {
            panel.hidden = panel.dataset.panel !== button.dataset.tab;
        });
    }),
);
document.querySelectorAll("[data-select]").forEach((select) => {
    const trigger = select.querySelector(".select-trigger");
    const menu = select.querySelector(".select-menu");
    trigger.addEventListener("click", () => {
        menu.hidden = !menu.hidden;
        trigger.setAttribute("aria-expanded", String(!menu.hidden));
    });
    menu.querySelectorAll("button").forEach((option) =>
        option.addEventListener("click", () => {
            trigger.querySelector("span").textContent = option.textContent;
            menu.hidden = true;
            trigger.setAttribute("aria-expanded", "false");
            menu.querySelectorAll("button").forEach((item) =>
                item.setAttribute("aria-selected", String(item === option)),
            );
            const input = select.querySelector("input");
            if (input) input.value = option.dataset.value;
            else {
                filter = option.dataset.value;
                pager.reset();
                draw();
            }
        }),
    );
});
const drawer = document.querySelector("#drawer");
const overlay = document.querySelector("#overlay");
function toggleDrawer(open) {
    drawer.classList.toggle("open", open);
    drawer.setAttribute("aria-hidden", String(!open));
    overlay.hidden = !open;
}
document
    .querySelector("#addUser")
    .addEventListener("click", () => toggleDrawer(true));
document
    .querySelector("#closeDrawer")
    .addEventListener("click", () => toggleDrawer(false));
document
    .querySelector("#cancelDrawer")
    .addEventListener("click", () => toggleDrawer(false));
overlay.addEventListener("click", () => toggleDrawer(false));

// NFR-43: corrections people asked for on their Profile. Approving one changes the account.
let dataRequests = [];
const requestsBody = document.querySelector("#requestsBody");
const requestStatus = document.querySelector("#requestStatus");
function drawRequests() {
    const visible = dataRequests.filter((item) => requestStatus.value === "all" || item.status === requestStatus.value);
    const tones = {open: "warning", approved: "success", rejected: "danger"};
    document.querySelector("#requestCount").dataset.open = String(dataRequests.filter((item) => item.status === "open").length);
    document.querySelector("#requestCount").textContent = document.querySelector("#requestCount").dataset.open;
    requestsBody.innerHTML = visible.map((item) => `<tr data-request-row data-status="${item.status}">
        <td><div class="person"><div><strong>${escapeHtml(item.name)}</strong><span>${escapeHtml(item.email)}</span></div></div></td>
        <td><span class="badge info">${escapeHtml(item.role)}</span></td><td><strong>${escapeHtml(item.field)}</strong></td>
        <td>${escapeHtml(item.current)}</td><td><strong>${escapeHtml(item.requested)}</strong>${item.message ? `<br><small>${escapeHtml(item.message)}</small>` : ""}</td>
        <td>${escapeHtml(item.submitted)}</td><td><span class="badge ${tones[item.status]}">${item.status[0].toUpperCase()}${item.status.slice(1)}</span></td>
        <td>${item.status === "open" ? `<button type="button" class="row-action" data-decide="approved" data-id="${item.id}">Approve</button> <button type="button" class="row-action danger-link" data-decide="rejected" data-id="${item.id}">Reject</button>` : ""}</td></tr>`).join("");
    document.querySelector("#requestsEmpty").hidden = visible.length > 0;
    requestsBody.querySelectorAll("[data-decide]").forEach((button) => button.addEventListener("click", async () => {
        const item = dataRequests.find((candidate) => String(candidate.id) === button.dataset.id);
        const approving = button.dataset.decide === "approved";
        if (!await window.dashboardConfirm({title: approving ? "Approve this correction?" : "Reject this request?", message: approving ? `${item.name}’s ${item.field.toLowerCase()} changes from ${item.current} to ${item.requested}. Check it against the university record first.` : `${item.name} is told the request was rejected. Nothing changes.`, confirmLabel: approving ? "Approve correction" : "Reject request", danger: !approving})) return;
        const response = await fetch(`${window.adminAccessApi.dataRequests}/${item.id}`, {method: "PATCH", headers: {"Content-Type": "application/json", "X-CSRF-TOKEN": window.adminCsrf, Accept: "application/json"}, body: JSON.stringify({decision: button.dataset.decide})});
        const payload = await response.json();
        if (!response.ok) { showToast(payload.message || "The decision could not be saved."); return; }
        showToast(`Request ${button.dataset.decide}.`);
        await loadRequests();
        if (approving) restoreUsers();
    }));
}
async function loadRequests() {
    try {
        const response = await fetch(window.adminAccessApi.dataRequests, {headers: {Accept: "application/json"}});
        if (!response.ok) throw new Error();
        dataRequests = await response.json();
        drawRequests();
    } catch { showToast("The correction requests could not be loaded."); }
}
requestStatus.addEventListener("change", drawRequests);
loadRequests();

const userFormRules = {
    first: (value) => {
        const name = value.trim();
        if (!name) return "First name is required.";
        if (name.length < 2) return "First name must contain at least 2 characters.";
        if (!/^[\p{L}][\p{L}\s'-]*$/u.test(name))
            return "Use letters, spaces, apostrophes, or hyphens only.";
        return "";
    },
    last: (value) => {
        const name = value.trim();
        if (!name) return "Last name is required.";
        if (name.length < 2) return "Last name must contain at least 2 characters.";
        if (!/^[\p{L}][\p{L}\s'-]*$/u.test(name))
            return "Use letters, spaces, apostrophes, or hyphens only.";
        return "";
    },
    email: (value) => {
        const email = value.trim().toLowerCase();
        if (!email) return "University email is required.";
        const domains = window.adminApprovedDomains || ["miuegypt.edu.eg"];
        if (!/^[^\s@]+@[^\s@]+$/i.test(email) || !domains.some((domain) => email.endsWith(`@${domain}`)))
            return `Use an approved university domain: ${domains.join(", ")}.`;
        if (users.some((user) => user.email.toLowerCase() === email))
            return "A user with this email already exists.";
        return "";
    },
};
function validateUserField(id) {
    const input = document.querySelector(`#${id}`);
    const error = document.querySelector(`[data-error="${id}"]`);
    const message = userFormRules[id](input.value);
    error.textContent = message;
    error.hidden = !message;
    input.classList.toggle("invalid", Boolean(message));
    input.setAttribute("aria-invalid", String(Boolean(message)));
    return !message;
}
Object.keys(userFormRules).forEach((id) => {
    const input = document.querySelector(`#${id}`);
    input.addEventListener("blur", () => validateUserField(id));
    input.addEventListener("input", () => {
        if (input.classList.contains("invalid")) validateUserField(id);
    });
});

document.querySelector("#userForm").addEventListener("submit", async (event) => {
    event.preventDefault();
    let valid = true;
    Object.keys(userFormRules).forEach((id) => {
        if (!validateUserField(id)) valid = false;
    });
    if (!valid) {
        document.querySelector("#userForm .invalid")?.focus();
        return;
    }
    const firstName = document.querySelector("#first").value.trim();
    const lastName = document.querySelector("#last").value.trim();
    const role = document.querySelector("#role").value;
    const roleLabel = role === "ta" ? "TA" : "Professor";
    let createdUser;
    try {
        createdUser = await fetch(window.adminAccessApi.users, {method: "POST", headers: {"Content-Type": "application/json", "X-CSRF-TOKEN": window.adminCsrf, Accept: "application/json"}, body: JSON.stringify({name: `${firstName} ${lastName}`, email: document.querySelector("#email").value.trim().toLowerCase(), role: roleLabel})}).then(async (response) => {
            const payload = await response.json();
            if (!response.ok) throw new Error(payload.message || Object.values(payload.errors || {})[0]?.[0] || "The user could not be created.");
            return payload;
        });
    } catch (error) {
        const errorNode = document.querySelector('[data-error="email"]');
        errorNode.textContent = error.message;
        errorNode.hidden = false;
        return;
    }
    users.unshift({
        id: createdUser.id,
        initials: `${firstName[0]}${lastName[0]}`.toUpperCase(),
        name: `${firstName} ${lastName}`,
        email: document.querySelector("#email").value.trim().toLowerCase(),
        role: roleLabel,
        status: "Active",
        active: "Just added",
    });
    toggleDrawer(false);
    document.querySelector("#userForm").reset();
    filter = "all";
    draw();
    showToast(`${firstName} ${lastName} was added successfully.`);
});
document.querySelector("#clearUserFilter").addEventListener("click", () => {
    filter = "all";
    document.querySelector('[data-panel="all"] [data-select] .select-trigger span').textContent = "All roles";
    draw();
});
restoreUsers();
document.querySelector("#userSearch").addEventListener("input", (event) => { searchTerm = event.target.value.trim().toLowerCase(); pager.reset(); draw(); });
document.querySelector("#userStatus").addEventListener("change", (event) => { statusFilter = event.target.value; pager.reset(); draw(); });
const usersPageState = new URLSearchParams(location.search).get("state");
const usersPageTab = new URLSearchParams(location.search).get("tab");
if (["all", "requests"].includes(usersPageTab)) {
    document.querySelector(`[data-tab="${usersPageTab}"]`)?.click();
}
if (usersPageState === "error") {
    document.querySelector("#usersToolbar").hidden = true;
    document.querySelector("#usersTableWrap").hidden = true;
    document.querySelector("#usersEmptyState").hidden = true;
    document.querySelector("#usersErrorState").hidden = false;
} else if (usersPageState === "empty") {
    document.querySelector("#usersTableWrap").hidden = true;
    document.querySelector("#usersEmptyState").hidden = false;
}
