const users = [
    {
        initials: "AH",
        name: "Aya Hassan",
        email: "aya.hassan@miuegypt.edu.eg",
        role: "Student",
        status: "Active",
        active: "Today",
        protected: true,
    },
    {
        initials: "PL",
        name: "Professor Lee",
        email: "lee@miuegypt.edu.eg",
        role: "Professor",
        status: "Active",
        active: "Today",
        protected: true,
    },
    {
        initials: "SA",
        name: "Sara Ahmed",
        email: "sara.ahmed@miuegypt.edu.eg",
        role: "TA",
        status: "Active",
        active: "Today",
        protected: true,
    },
    {
        initials: "DL",
        name: "Dr. Lina Haddad",
        email: "lina.haddad@miuegypt.edu.eg",
        role: "Student",
        status: "Pending role",
        active: "Never",
        protected: false,
    },
    {
        initials: "NK",
        name: "Nadia Karim",
        email: "nadia.karim@miuegypt.edu.eg",
        role: "Student",
        status: "Deactivated",
        active: "Sep 28",
        protected: false,
    },
];
(window.adminSessionUsers || []).forEach((record) => {
    if (users.some((user) => user.email.toLowerCase() === String(record.email).toLowerCase())) return;
    const parts = String(record.name).trim().split(/\s+/);
    users.push({
        initials: parts.slice(0, 2).map((part) => part[0]).join("").toUpperCase(),
        name: record.name, email: record.email, role: record.role, status: record.status || "Active",
        active: "Imported", protected: record.role === "Student",
    });
});
const body = document.querySelector("#usersBody");
const toast = document.querySelector("#toast");
const toastMessage = document.querySelector("#toastMessage");
let filter = "all";
let statusFilter = "all";
let searchTerm = "";
let pendingDeactivationIndex = null;
let pendingStatusAction = null;
let statusDialogTrigger = null;

async function persistUsers(audit) {
    return audit;
}
async function restoreUsers() {
    try {
        const response = await fetch(window.adminAccessApi.users, {headers: {"Accept": "application/json"}});
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.message || "Users could not be loaded.");
        const records = (payload.data || []).map((record) => ({
            id: record.id,
            initials: String(record.name).trim().split(/\s+/).slice(0,2).map((part)=>part[0]).join("").toUpperCase(),
            name: record.name,
            email: record.email,
            role: record.role,
            status: record.deleted_at ? "Soft deleted" : record.status === "deactivated" ? "Deactivated" : record.status === "pending role" ? "Pending role" : "Active",
            active: record.updated_at ? new Date(record.updated_at).toLocaleDateString() : "Never",
            protected: Number(record.projects_count || 0) > 0 || Number(record.eligible_courses_count || 0) > 0,
        }));
        users.splice(0, users.length, ...records); draw();
    } catch (error) { showToast(error.message); }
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
function draw() {
    const visible = visibleUsers();
    body.innerHTML = visible
        .map(
            ({ user, index }) => `<tr data-user-index="${index}">
    <td><input type="checkbox" class="user-check" value="${index}" aria-label="Select ${user.name}"></td>
    <td><div class="person"><span class="avatar">${user.initials}</span><div><strong>${user.name}</strong><span>${user.email}</span></div></div></td>
    <td><span class="badge info">${user.role}</span></td>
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
    if (!eligible.length) { showToast("No selected accounts are eligible. Choose active Student or Pending role accounts."); return; }
    try { await Promise.all(eligible.map((index) => fetch(`${window.adminAccessApi.users}/${users[index].id}`, {method:"PATCH",headers:{"Content-Type":"application/json","X-CSRF-TOKEN":window.adminCsrf,Accept:"application/json"},body:JSON.stringify({role})}).then(async(response)=>{if(!response.ok)throw new Error((await response.json()).message||"Role update failed.");}))); }
    catch(error){ showToast(error.message); return; }
    eligible.forEach((index) => {
        users[index].role = role;
        if (users[index].status === "Pending role")
            users[index].status = "Active";
    });
    draw();
    persistUsers({action: `Assigned ${role} role`, target: `${eligible.length} account${eligible.length === 1 ? "" : "s"}`, result: "Success", reason: "Eligible verified accounts only", before: "Student", after: role, details: excluded ? `${excluded} ineligible selection${excluded === 1 ? " was" : "s were"} excluded.` : "All selected accounts were eligible."});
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
        ? `<strong>${user.name}</strong> will be able to sign in and access the workspace again.`
        : permanentDeleting ? `<strong>${user.name}</strong> will be removed from this demonstration. This separate action cannot be undone.`
        : softDeleting ? `<strong>${user.name}</strong> will move to Soft deleted while retained history remains available.`
        : `<strong>${user.name}</strong> will no longer be able to sign in or access the workspace.`;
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
                : await fetch(base, {method:"DELETE",headers:{"X-CSRF-TOKEN":window.adminCsrf,Accept:"application/json"}});
        if (!response.ok) { const payload=await response.json(); throw new Error(payload.message||"The account change could not be saved."); }
    } catch(error) { showToast(error.message); return; }
    if (action === "permanent-delete") {
        const name = user.name;
        users.splice(pendingDeactivationIndex, 1);
        closeDeactivateDialog(); draw();
        persistUsers({action: "Permanently deleted account", target: name, result: "Success", reason: "Eligible soft-deleted account without protected records", before, after: "Removed"});
        showToast(`${name} was permanently deleted.`); return;
    }
    user.status = activating ? "Active" : action === "soft-delete" ? "Soft deleted" : "Deactivated";
    if (activating) user.active = "Today";
    closeDeactivateDialog();
    draw();
    persistUsers({action: activating ? "Activated account" : action === "soft-delete" ? "Soft-deleted account" : "Deactivated account", target: user.name, result: activating ? "Success" : "History retained", before, after: user.status, details: "Historical project records, submissions, activity, and role history remain available."});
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

const reviewDrawer = document.querySelector("#reviewDrawer");
const reviewOverlay = document.querySelector("#reviewOverlay");
function toggleReview(open) {
    reviewDrawer.classList.toggle("open", open);
    reviewDrawer.setAttribute("aria-hidden", String(!open));
    reviewOverlay.hidden = !open;
}
function resolvePending(approved) {
    if (approved) {
        const user = users.find(
            (item) => item.email === "lina.haddad@miuegypt.edu.eg",
        );
        user.role = "Professor";
        user.status = "Active";
        user.active = "Today";
    }
    document.querySelector("#pendingCount").textContent = "0";
    document.querySelector("#pendingSummary").textContent =
        "No accounts awaiting approval";
    document.querySelector("#pendingTable").hidden = true;
    document.querySelector("#pendingEmpty").hidden = false;
    toggleReview(false);
    draw();
    showToast(
        approved
            ? "Dr. Lina Haddad was approved as Professor."
            : "Dr. Lina Haddad’s role request was rejected.",
    );
}
document
    .querySelector("#reviewPending")
    .addEventListener("click", () => toggleReview(true));
document
    .querySelector("#closeReview")
    .addEventListener("click", () => toggleReview(false));
reviewOverlay.addEventListener("click", () => toggleReview(false));
document
    .querySelector("#approvePending")
    .addEventListener("click", () => resolvePending(true));
document
    .querySelector("#rejectPending")
    .addEventListener("click", () => resolvePending(false));

const dataRequestDrawer = document.querySelector("#dataRequestDrawer");
const dataRequestOverlay = document.querySelector("#dataRequestOverlay");
const requestRow = document.querySelector("[data-request-row]");
function toggleDataRequest(open) {
    dataRequestDrawer.classList.toggle("open", open);
    dataRequestDrawer.setAttribute("aria-hidden", String(!open));
    dataRequestOverlay.hidden = !open;
}
function resolveDataRequest(status) {
    requestRow.dataset.status = status.toLowerCase();
    const badge = requestRow.querySelector("[data-request-badge]");
    badge.textContent = status;
    badge.className = `badge ${status === "Approved" ? "success" : "danger"}`;
    const action = requestRow.querySelector("#reviewDataRequest");
    action.textContent = "Reviewed";
    action.disabled = true;
    document.querySelector('[data-tab="requests"] span').textContent = "0";
    toggleDataRequest(false);
    showToast(`Aya Hassan’s data request was ${status.toLowerCase()}.`);
}
document
    .querySelector("#reviewDataRequest")
    .addEventListener("click", () => toggleDataRequest(true));
document
    .querySelector("#closeDataRequest")
    .addEventListener("click", () => toggleDataRequest(false));
dataRequestOverlay.addEventListener("click", () => toggleDataRequest(false));
document
    .querySelector("#approveDataRequest")
    .addEventListener("click", () => resolveDataRequest("Approved"));
document
    .querySelector("#rejectDataRequest")
    .addEventListener("click", () => resolveDataRequest("Rejected"));

const requestStatusSelect = document.querySelector("#requestStatusSelect");
const requestStatusTrigger =
    requestStatusSelect.querySelector(".select-trigger");
const requestStatusMenu = requestStatusSelect.querySelector(".select-menu");
requestStatusTrigger.addEventListener("click", () => {
    requestStatusMenu.hidden = !requestStatusMenu.hidden;
    requestStatusTrigger.setAttribute(
        "aria-expanded",
        String(!requestStatusMenu.hidden),
    );
});
requestStatusMenu.querySelectorAll("button").forEach((option) =>
    option.addEventListener("click", () => {
        const status = option.dataset.requestStatus;
        requestStatusTrigger.querySelector("span").textContent =
            option.textContent;
        requestStatusMenu.hidden = true;
        requestStatusTrigger.setAttribute("aria-expanded", "false");
        requestStatusMenu
            .querySelectorAll("button")
            .forEach((item) =>
                item.setAttribute("aria-selected", String(item === option)),
            );
        const visible =
            status === "all" || requestRow.dataset.status === status;
        requestRow.hidden = !visible;
        document.querySelector("#requestsEmpty").hidden = visible;
    }),
);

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
    persistUsers({action: "Created staff account", target: `${firstName} ${lastName}`, result: "Success", reason: "Approved university domain and unique email", before: "No account", after: role === "ta" ? "TA" : "Professor"});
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
draw();
restoreUsers();
document.querySelector("#userSearch").addEventListener("input", (event) => { searchTerm = event.target.value.trim().toLowerCase(); draw(); });
document.querySelector("#userStatus").addEventListener("change", (event) => { statusFilter = event.target.value; draw(); });
const usersPageState = new URLSearchParams(location.search).get("state");
const usersPageTab = new URLSearchParams(location.search).get("tab");
if (["all", "pending", "requests"].includes(usersPageTab)) {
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
