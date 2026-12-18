# SRS check

The `phase2` branch checked against the SRS of Dec 14 2026 (FR-01 to FR-115 and NFR-01 to NFR-62), on Dec 18 2026.

- **Done**: built and enforced on the server, or visible in the code.
- **Partial**: the row says what is missing.
- **Not tested**: built, but not tried in the conditions the SRS asks for.

Automated tests run with `php artisan test`, on SQLite.

## Still to do

1. Run the tests, the speed check and one restore test on MySQL 8.
2. Supply reviewed training data for the risk model.
3. Install Ollama and Chroma, name who reviewed the 50 questions, and run the evaluation.
4. Try the app in Firefox, Safari and on a real phone.

## Accounts and access

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| FR-01 | Done | Sign-up with a confirmed email from a domain the Admin allows, for every kind of account. |
| FR-02 | Done | Admin Users page and the staff CSV import. |
| FR-03 to FR-06 | Done | One message for every failed sign-in, 30-minute sessions, hashed passwords of 8 characters or more, password reset, one role per account. |
| FR-07 | Done | Deactivation keeps records. Permanent deletion needs a soft-deleted account with no academic records and its own confirmation. |
| FR-08 | Done | Role and membership checks on every route; tests open other people's addresses directly. |
| FR-09 | Done | A first-visit tour that can be skipped, for every role. |
| FR-10, FR-11 | Done | Profile, Help with FAQ and problem report, and the home page. |
| FR-12 | Done | The Admin sets a course allowance from 0 to 3, checked when a project is created. |

## Projects

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| FR-13 to FR-15 | Done | Type badges, independent projects with up to 10 members, and no way to change the type. |
| FR-16, FR-17 | Done | The Create Project wizard, with a draft that saves while typing. |
| FR-18, FR-19 | Done | Publishing notifies people and opens the board and calendar. Published projects can be edited, with confirmation and a notice to students. |
| FR-20, FR-24 | Done | Completing, archiving and confirmed deletion, with a one-year retention period that starts when the professor marks the project Completed. |
| FR-21, FR-22 | Done | Project Overview, and My Projects with search, filters and archived projects. |
| FR-23 | Done | A professor can copy a past project's structure. |
| FR-25 | Not needed | Leader-proposed projects are excluded from the first release. |

## Professor supervision

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| FR-26, FR-27 | Done | Dashboard, and milestones with a description, deliverable types and date checks. |
| FR-28 | Done | The professor picks students from the Admin's imported accounts or adds them by email. Unknown emails go to the Admin. |
| FR-29, FR-30 | Done | Team rules, and TA access for each project as Comment-only or Full review. |
| FR-31, FR-32 | Done | Project health, and reports as CSV and PDF. The PDF prints Western letters only, so use the CSV for Arabic names. |
| FR-33, FR-34 | Done | Audit log for sensitive actions, and broadcasts to a project or course. |

## Teams and membership

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| FR-35 to FR-38 | Done | Requests (5 pending at most), the lock at the deadline, and Auto and Manual placement. |
| FR-39 to FR-45 | Done | Leaders, team names, leave requests, removing, moving, merging and splitting, with warnings below the minimum size. |
| FR-46, FR-47 | Done | Invitations that expire after 7 days, join code, join requests, removing members, handing over leadership, and leaving. |
| FR-48 | Done | Someone removed from a project can still read their own records until the retention period ends. |

## Tasks and blockers

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| FR-49 to FR-57 | Done | Official tasks, sub-tasks, four columns, flags, history, overdue notices, comments, mentions, My Tasks and Team Board. |
| FR-58 | Done | Blockers in five categories, which staff or the independent leader acknowledge, answer and resolve. |

## Submissions, review and grades

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| FR-59 to FR-61 | Done | Only the academic leader submits. Every version is kept. Submissions close at the deadline unless the professor enters an extension. |
| FR-62 to FR-66 | Done | Six statuses, the review queue, drafts, TA feedback without grades, and the professor's final decision. |
| FR-67 to FR-69 | Done | Team grade with one decimal place and optional adjustments, locked once released. Disputes are by email. |

## Deadlines, communication and files

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| FR-70 to FR-72 | Done | Whole-team extensions that keep the original date, and reminders 3 days and 1 day before. |
| FR-73 | Done | A calendar page for students, professors and TAs, with personal reminders. |
| FR-74, FR-75 | Done | Project chat, task comments, broadcasts, and notifications in the app and by email with preferences. |
| FR-76 | Done | The listed file types up to 25 MB each, stored in the database. |

## Teaching assistants

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| FR-77 to FR-82 | Done | Dashboard, assigned projects only, deadlines, chat, issues, and the two permission levels. |
| FR-83 | Done | A full-review TA can create official tasks. |

## Risk and contribution

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| FR-84, FR-102 | Partial | The calculation, bands, reasons and local service are built. No reviewed training data was supplied, so there is no approved model and Risk Radar shows no estimate. |
| FR-85, FR-86 | Done | Alerts go only to the project's people. Evidence is listed by kind and never added into a score. |
| FR-87 | Not built | “Could, if time allows”: dependency tracking, meeting-to-tasks, smart assignment. |

## Administration and dashboards

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| FR-88 to FR-90 | Done | CSV imports with preview and conflicts, record management, semesters, courses and ownership transfer. |
| FR-91 | Done | The Admin opens a project for support with a reason, and it is logged. |
| FR-92 to FR-95 | Done | Student Dashboard, navigation by role, page states, and an access page where people can request access or report a problem. |

## Interfaces

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| FR-96, FR-100 | Done | Responsive pages, CSV import, and CSV and PDF export. |
| FR-97, FR-98 | Not tested | Built for MySQL 8, with LONGBLOB columns for files. All tests ran on SQLite, so a run on MySQL is still needed, including a 25 MB file. |
| FR-99 | Not tested | `.env.example` points to Mailpit. Messages were checked in tests, not in a real inbox. |
| FR-101 | Done | Optional and read-only. The leader connects a repository and branch, public by name or private by signing in on GitHub, each member opts in, and every commit shows beside its milestone for the team, the professor and the TA. Tried against GitHub with this repository on Dec 18 2026: 84 commits, the same as `git log`. A username typed by a student isn't proof of identity; signing in on GitHub is. Private repositories need Milestone to be registered on GitHub first (docs/operations.md), and are tested with stand-in answers only. |
| FR-103 | Partial | Notifications are polled every minute. HTTPS has to be set up on the demonstration computer (see `docs/operations.md`). |

## Student course assistant

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| FR-104 to FR-113 | Partial | Built, with permission checks, references, no stored conversations and clear states. It is off by default and was tested with stand-ins, because Ollama and Chroma weren't installed. |
| FR-114, FR-115 | Not tested | 50 questions are in `docs/assistant-evaluation`. A person has to review them, then run the evaluation with the real models. |

## Performance

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| NFR-01, NFR-02, NFR-04 | Partial | Dec 18, SQLite, 20 people at once: 95% of searches within 1.57 s (limit 2 s), file lists within 1.85 s (limit 3 s), 20 submissions of 1 MB in 8.4 s (limit 60 s). Not measured on MySQL. |
| NFR-03, NFR-05 | Not tested | Risk calculation time, and slowdown at peak load. |
| NFR-06 | Done | `AcceptanceSeeder` and `php artisan acceptance:measure`. |
| NFR-07, NFR-08 | Done | Cached course list and Admin figures, and database indexes. |

## Security

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| NFR-09 to NFR-12 | Done | Hashed passwords, a 15-minute lockout after five failures, optional two-factor sign-in for Admins, and the audit log. |
| NFR-13, NFR-14 | Set-up | Cookies are HTTP-only. Set `SESSION_SECURE_COOKIE=true` and use HTTPS. |
| NFR-15 to NFR-17 | Done | Authorized access, escaping, query bindings, server validation, and rate limits. |
| NFR-18 | Done | On Dec 18 `composer audit --locked` and `npm audit` listed no known vulnerabilities. Run `composer install` and `npm install` to get the updated versions. |

## Reliability

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| NFR-19 | Not tested | Depends on the demonstration itself. |
| NFR-20, NFR-23 to NFR-25 | Done | Transactions, drafts kept after a failure, plain error pages, and queued retries. |
| NFR-21 | Partial | Daily backups, keeping 7 daily and 4 weekly copies, are built. They need the scheduler running and MySQL. |
| NFR-22 | Not done | A person has to do one restore test before submission. The steps are in `docs/operations.md`. |

## Usability

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| NFR-26, NFR-28 to NFR-33 | Done | Shared components, labels beside colours, confirmations, short paths, reduced motion, Help on every page, and layouts that fit 360 px. |
| NFR-27 | Partial | Labels, contrast tokens and keyboard use were checked on the main pages. There was no full WCAG 2.1 AA audit or screen reader test. |

## Maintainability

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| NFR-34 to NFR-36 | Done | MVC, shared styles, and settings in `.env`. |
| NFR-37 | Partial | Automated tests cover every listed flow. The phase 2 Testing Document is a separate deliverable. |
| NFR-38 | Partial | Laravel 13 and PHP 8.5 are used. MySQL 8 is not tested yet. |
| NFR-39 | Not tested | Only a Chromium browser was used. Firefox, Safari and real phones remain. |
| NFR-40 | Partial | Technical notes are in `docs`. The System Design Document is a separate deliverable. |

## Privacy, operations and language

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| NFR-41 | For the team | Check the university's rules on student data. |
| NFR-42 to NFR-45 | Done | People can see their stored data and ask for corrections. Credits are in `docs/credits.md`. Risk and contribution never become grades. |
| NFR-46 to NFR-49 | Done | 90-day logs, the Admin System page, deployment steps, and a monitored scheduler. |
| NFR-50 | Partial | Only the tour, assistant and error pages keep their text in language files. |
| NFR-51 | Not built | “Could”: right-to-left layout. |
| NFR-52, NFR-53 | Done | The date format people choose, and neutral wording. |

## Retention and data security

| ID | Status | Where, or what is missing |
| --- | --- | --- |
| NFR-54 to NFR-60 | Done | Retention, history, a read-only audit log, import rules, and protection against injection and forged requests. |
| NFR-61, NFR-62 | Done | Uploads are checked and stored in the database, downloads need permission, and sessions last 30 minutes. |
