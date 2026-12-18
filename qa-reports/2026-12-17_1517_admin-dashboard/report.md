# Milestone Admin Dashboard QA

- Timestamp: 2026-12-17 15:17 Africa/Cairo
- Commit: `01560b7`
- Verdict: **FAIL**
- Score: **76/100**
- Findings: 0 Critical, 1 High, 3 Medium, 1 Low

## Release blocker

The Admin dashboard currently has two sources of truth. Users and the main Courses & Terms UI still use session-backed Phase 1 snapshots, while adjacent access-control features read Phase 2 database APIs. This can produce inconsistent records between sections and administrator sessions.

## Verification

- 47 Admin routes mapped.
- Laravel: 198 tests; 196 passed, 2 skipped; 2,363 assertions.
- Vite production build: passed.
- Application logs: no verified Admin production error; only expected errors emitted by a test designed to exercise failure handling.
- Browser automation: unavailable, so the required viewport matrix, screenshots, keyboard traversal and console/network capture are unverified.
- Mailpit/SMTP: unverified.

## Findings

### ADMIN-001 — HIGH — Split session/database state

The main Users and Courses interfaces use per-session snapshots, but TA access and Phase 2 APIs use database records. Replace the snapshot workflows with the typed database APIs.

### ADMIN-002 — MEDIUM — Scheduled in-app announcements publish immediately

Scheduled announcements mark in-app deliveries sent immediately. Keep these deliveries pending and publish them at `scheduled_for`.

### ADMIN-003 — MEDIUM — Notification read/dismiss state is browser-local

Read and dismiss actions use localStorage only. Persist recipient state in the database.

### ADMIN-004 — MEDIUM — Rendered HTML is stored as application state

Courses saves and restores HTML strings. Migrate fully to structured database records and remove the prototype endpoint.

### ADMIN-005 — LOW — Browser QA blocked

Responsive, visual, keyboard, console and network checks remain unverified because the browser host was unavailable.

## Regression

Previously reported fake announcement/TA persistence, semester lifecycle, dialog naming, corrupted punctuation and hard-coded recovery-link issues are verified fixed through source/tests. The prior demo-state architecture and unavailable browser coverage remain.

## Fix order

- P1: ADMIN-001
- P2: ADMIN-002, ADMIN-003, ADMIN-004
- P3: ADMIN-005

