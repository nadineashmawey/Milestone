@extends('layouts.admin')

@section('title', 'Users and Roles')
@section('page-class', 'page users')

@push('styles')
    <link rel="stylesheet" href="{{ route('admin.assets.css', ['path' => 'pages/admin-users.css']) }}">
@endpush

@section('content')
<x-admin.page-header eyebrow="Admin · Access control" title="Users and roles" description="One role per account. Historical records remain after deactivation.">
                    <div>
                        <button class="btn" id="addUser">+ Add user</button>
                        <a class="btn secondary" href="{{ route('admin.imports') }}"
                            >Import CSV</a
                        >
                    </div>
</x-admin.page-header>
                <nav class="tabs" role="tablist">
                    <button data-tab="all" aria-selected="true">
                        All users</button
                    ><button data-tab="requests" aria-selected="false">
                        Requests and access <span id="requestCount">0</span>
                    </button>
                </nav>
                <section class="users-panel" data-panel="all">
                    <div class="toolbar" id="usersToolbar">
                        <label class="user-search"><span class="sr-only">Search users</span><input class="control" id="userSearch" type="search" placeholder="Search name or email"></label>
                        <div class="select" data-select>
                            <button
                                class="select-trigger"
                                aria-expanded="false"
                            >
                                <span>All roles</span
                                ><svg viewBox="0 0 24 24">
                                    <path d="m7 10 5 5 5-5" />
                                </svg>
                            </button>
                            <div class="select-menu" hidden>
                                <button data-value="all" aria-selected="true">
                                    All roles</button
                                ><button data-value="student">Student</button
                                ><button data-value="professor">
                                    Professor</button
                                ><button data-value="ta">TA</button>
                                <button data-value="admin">Admin</button>
                            </div>
                        </div>
                        <label class="status-filter"><span class="sr-only">Account status</span><select class="control" id="userStatus"><option value="all">All statuses</option><option value="active">Active</option><option value="deactivated">Deactivated</option><option value="soft deleted">Soft deleted</option></select></label>
                        <div class="bulk">
                            <span id="selectionCount">0 selected</span
                            ><button
                                class="btn secondary"
                                id="assignProfessor"
                                disabled
                            >
                                Assign professor role</button
                            ><button
                                class="btn secondary"
                                id="assignTa"
                                disabled
                            >
                                Assign TA role
                            </button>
                        </div>
                    </div>
                    <div class="table-wrap" id="usersTableWrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Select</th>
                                    <th>User</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th>Last active</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="usersBody"></tbody>
                        </table>
                    </div>
                    <div class="card page-state" id="usersEmptyState" hidden>
                        <span class="state-icon">0</span>
                        <h2>No users found</h2>
                        <p>
                            No users match the selected role. Choose another
                            role or add a user.
                        </p>
                        <button
                            class="btn secondary"
                            type="button"
                            id="clearUserFilter"
                        >
                            Show all users
                        </button>
                    </div>
                    <div
                        class="card page-state error-state"
                        id="usersErrorState"
                        hidden
                    >
                        <span class="state-icon">!</span>
                        <h2>Users could not be loaded</h2>
                        <p>
                            Something went wrong while loading university
                            accounts. Try again.
                        </p>
                        <button
                            class="btn"
                            type="button"
                            onclick="location.href = @json(route('admin.users'))"
                        >
                            Retry
                        </button>
                    </div>
                </section>
                <section class="users-panel" data-panel="requests" hidden>
                    <div class="toolbar request-toolbar">
                        <div>
                            <strong>Data-change requests</strong>
                            <p>
                                Review corrections submitted by university
                                users.
                            </p>
                        </div>
                        <div class="field request-status-field">
                            <span>Status</span>
                            <select class="control" id="requestStatus" aria-label="Request status"><option value="open">Open</option><option value="all">All statuses</option><option value="approved">Approved</option><option value="rejected">Rejected</option></select>
                        </div>
                    </div>
                    <div class="table-wrap">
                        <table class="request-table">
                            <thead>
                                <tr>
                                    <th>Requester</th>
                                    <th>Role</th>
                                    <th>Field</th>
                                    <th>Current value</th>
                                    <th>Requested value</th>
                                    <th>Submitted</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="requestsBody"></tbody>
                        </table>
                        <div class="empty" id="requestsEmpty" hidden>
                            No data requests match this filter.
                        </div>
                    </div>
                    <section class="access-settings-grid" aria-label="Administrative access settings">
                        <article class="card access-settings-card">
                            <header><div><h2>Approved email domains</h2><p>Only active domains can create accounts or pass CSV validation.</p></div><span class="badge info" id="activeDomainCount">0 active</span></header>
                            <form id="domainForm" class="domain-form" novalidate><label><span class="sr-only">New university domain</span><input class="control" id="domainInput" placeholder="faculty.miuegypt.edu.eg" autocomplete="off"></label><button class="btn" type="submit">Add domain</button><p class="error" id="domainError" hidden></p></form>
                            <div class="domain-list" id="domainList"><p class="settings-loading">Loading approved domains…</p></div>
                            <p class="settings-status" id="domainStatus" role="status" aria-live="polite"></p>
                        </article>
                        <article class="card access-settings-card roster-review-card">
                            <header><div><h2>Roster review</h2><p>Conflicting CSV records are retained until an administrator resolves them.</p></div><span class="badge warning" id="rosterConflictCount">0 open</span></header>
                            <div class="roster-review-list" id="rosterReviewList"><p class="settings-loading">Loading roster conflicts…</p></div>
                            <div class="empty" id="rosterReviewEmpty" hidden>No unresolved roster conflicts.</div>
                            <p class="settings-status" id="rosterStatus" role="status" aria-live="polite"></p>
                        </article>
                    </section>
                </section>
@endsection

@push('overlays')
            <div class="overlay" id="overlay" hidden></div>
            <aside class="drawer" id="drawer" aria-hidden="true">
                <button class="drawer-close" id="closeDrawer">×</button>
                <p class="eyebrow">Admin · Account creation</p>
                <h2>Add user</h2>
                <form id="userForm" novalidate>
                    <div class="name-grid">
                        <div class="field">
                            <label for="first">First name</label
                            ><input
                                class="control"
                                id="first"
                                maxlength="50"
                                autocomplete="given-name"
                                required
                            />
                            <p class="error" data-error="first" hidden></p>
                        </div>
                        <div class="field">
                            <label for="last">Last name</label
                            ><input
                                class="control"
                                id="last"
                                maxlength="50"
                                autocomplete="family-name"
                                required
                            />
                            <p class="error" data-error="last" hidden></p>
                        </div>
                    </div>
                    <div class="field">
                        <label for="email">University email</label
                        ><input
                            class="control"
                            id="email"
                            type="email"
                            placeholder="name@miuegypt.edu.eg"
                            autocomplete="email"
                            required
                        />
                        <p class="error" data-error="email" hidden></p>
                    </div>
                    <div class="field">
                        <span>Role</span>
                        <div class="select" data-select>
                            <input
                                type="hidden"
                                id="role"
                                value="professor"
                            /><button type="button" class="select-trigger">
                                <span>Professor</span
                                ><svg viewBox="0 0 24 24">
                                    <path d="m7 10 5 5 5-5" />
                                </svg>
                            </button>
                            <div class="select-menu" hidden>
                                <button
                                    data-value="professor"
                                    aria-selected="true"
                                >
                                    Professor</button
                                ><button data-value="ta">TA</button>
                            </div>
                        </div>
                    </div>
                    <p class="review-note">They choose their own password with “Forgot password?” on the sign-in page.</p>
                    <div class="drawer-actions">
                        <button
                            type="button"
                            class="btn secondary"
                            id="cancelDrawer"
                        >
                            Cancel</button
                        ><button class="btn">Add user</button>
                    </div>
                </form>
            </aside>
            <div class="overlay" id="deactivateOverlay" hidden></div>
            <section
                class="deactivate-dialog"
                id="deactivateDialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="deactivateTitle"
                hidden
            >
                <span
                    class="deactivate-icon"
                    id="statusDialogIcon"
                    aria-hidden="true"
                    >!</span
                >
                <p class="eyebrow">Admin · Account access</p>
                <h2 id="deactivateTitle">Deactivate account?</h2>
                <p id="statusDialogMessage"></p>
                <aside class="history-notice" id="statusDialogNotice">
                    Historical project records, submissions, activity, and role
                    history will remain available.
                </aside>
                <div class="deactivate-actions">
                    <button
                        type="button"
                        class="btn secondary"
                        id="cancelDeactivate"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="btn danger-button"
                        id="confirmDeactivate"
                    >
                        Confirm deactivation
                    </button>
                </div>
            </section>
            <div class="toast" id="toast" hidden>
                <div>
                    <strong>Done</strong>
                    <p id="toastMessage">User added successfully.</p>
                </div>
                <button type="button" id="closeToast">×</button>
            </div>
@endpush

@push('scripts')
    <script>window.adminApprovedDomains = @json(config('demo.university_domains', ['miuegypt.edu.eg'])); window.adminCsrf = @json(csrf_token()); window.adminAccessApi = {domains: @json(route('admin.api.domains.index')), users: @json(route('admin.api.users.index')), conflicts: @json(route('admin.imports.conflicts')), conflictBase: @json(url('/admin/imports/conflicts')), dataRequests: @json(route('admin.api.data-requests.index'))};</script>
    <script src="{{ route('admin.assets.js', ['path' => 'pages/admin-users.js']) }}"></script>
    <script src="{{ route('admin.assets.js', ['path' => 'pages/admin-access-settings.js']) }}"></script>
@endpush
