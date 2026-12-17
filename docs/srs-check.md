# SRS check

The merged `zina/phase1` branch checked against every requirement in the SRS, on Dec 17 2026 and updated Dec 18 after building the missing backend for Jana's, Habiba's and Raghad's pages. "Done" means the rule is
enforced on the server and covered by a test, or is visible in the code; "Partial" says what is missing; "Missing"
means there is no working backend. Owners are the people whose pages the requirement lives on.

Automated tests: `php artisan test` (294 passing, 2 skipped). They run on SQLite; nothing was measured on MySQL yet.

## Accounts and access

| ID | Status | Where, or what is missing | Owner |
| --- | --- | --- | --- |
| ACC-1 | Done | Self-registration with a confirmation email; an unconfirmed account can't sign in (`AccountSecurityTest`). Staff come from the Admin. | Jana, Habiba |
| ACC-2 | Done | Admin users page and staff CSV import assign roles. | Habiba |
| ACC-3 | Done | Same message for an unknown email and a wrong password. | Jana |
| ACC-4 | Done | `SESSION_LIFETIME=30`; passwords at least 8 characters, hashed. | Jana |
| ACC-5 | Done | `/forgot-password` and `/reset-password`; sign out. Admin-created accounts set their first password this way. | Jana |
| ACC-6 | Done | One `role` per user; the Admin replaces it, never adds a second. | Habiba |
| ACC-7 | Done | Deactivation keeps history. Permanent deletion is turned off until DEC-01 (`AdminUserController::destroy`). | Habiba |
| ACC-8 | Done | Role middleware on every route group, `ProjectPolicy`, `AcademicAccess`; TAs can view but never edit a project. | All |
| ACC-9 | Partial | Students get a skippable first-visit tour. Professors, TAs and Admins get none. | Zina |
| ACC-10 | Done | Profile: email, student ID and role read-only. Help has an FAQ and a problem report form. | Zina |
| ACC-11 | Done | Home page. | Zina |
| ACC-12 | Done | No limit on projects per student; DEC-04 is still open. | â€” |

## Projects

| ID | Status | Where, or what is missing | Owner |
| --- | --- | --- | --- |
| PRJ-1 | Done | Type badge on project cards, dashboards, Milestones and Team. | All |
| PRJ-2 | Done | Create an independent project, become its leader, invite up to 10. | Jana, Zina |
| PRJ-3 | Done | No way to change a project's type. | â€” |
| PRJ-4 | Done | Create Project wizard. | Nadine |
| PRJ-5 | Partial | Drafts are saved and hidden from students; there is no autosave while typing. | Nadine |
| PRJ-6 | Partial | Publishing notifies students and TAs and puts milestones in the calendar data. There's no task board to open (see Tasks). | Nadine, Jana |
| PRJ-7 | Done | Edits to a published project need confirmation and notify students. | Nadine |
| PRJ-8 | Done | Only drafts can be deleted; others are archived (Admin projects). | Habiba |
| PRJ-9 | Done | The project overview reads the team, board counts, next milestone, open tasks and broadcasts from the database. | Jana (built by Zina) |
| PRJ-10 | Done | My Projects lists every academic and independent project from the database, with search and Academic, Independent and Completed filters. | Jana (built by Zina) |
| PRJ-11 | Missing (Could) | Copy a previous semester's project. | Nadine |
| PRJ-12 | Missing | Academic projects don't become read-only 30 days after the semester ends. | Habiba, Nadine |
| PRJ-13 | Missing (Could) | Leader-proposed academic projects. | â€” |

## Professor supervision

| ID | Status | Where, or what is missing | Owner |
| --- | --- | --- | --- |
| PROF-1 | Done | Professor Dashboard: figures, needs attention, project cards, deadlines, activity, quick actions, next step. | Zina |
| PROF-2 | Done | Milestones with deliverable types; date order and semester checked. | Nadine |
| PROF-3 | Done | Decided by Zina on Dec 17: the Admin imports the accounts that can sign in to Milestone (CSV), and the professor picks which of the course's students are on each project when creating or editing it. The code already works this way. | Nadine, Habiba |
| PROF-4 | Done | Team size, formation deadline, Auto or Manual. | Nadine |
| PROF-5 | Partial | Comment-only or full review, at most 2 TAs a project. TA invitations don't expire after 7 days yet (DEC-05). | Nadine, Habiba |
| PROF-6 | Done | Risk Radar and the dashboard's at-risk teams with reasons. | Nadine, Zina |
| PROF-7 | Partial | CSV reports for submissions, extensions and risk. No contribution-per-student report, no PDF. | Nadine |
| PROF-8 | Done | Publishing, deadline changes, removals, TA access and grades are audit-logged. | All |
| PROF-9 | Done | The professor broadcasts to one project or to all their projects in the course; students and TAs are notified and see it in chat. | Habiba, Nadine (built by Zina) |

## Teams and membership

| ID | Status | Where, or what is missing | Owner |
| --- | --- | --- | --- |
| TEAM-1 | Done | Send, accept, decline, withdraw; at most 5 pending. | Zina |
| TEAM-2 | Done | Requests close at the formation deadline. | Zina |
| TEAM-3 | Done | At the deadline teams lock and pending requests are cancelled (`teams:lock`, every 15 minutes). | Zina |
| TEAM-4 | Done | Auto mode places students without a team at random, then forms new teams that reach the minimum; the professor hears who is left. Manual mode only tells the professor. | Zina |
| TEAM-5 | Done | Professor Teams assigns or replaces the leader; there is no vote. | Jana (built by Zina) |
| TEAM-6 | Partial | Only the leader submits, and can't remove members in academic projects. Tasks and the board are not built (see Tasks). | Zina, Jana |
| TEAM-7 | Done | New teams are named Team N. | Zina |
| TEAM-8 | Done | Students send a leave request; the professor approves (optionally into another team) or rejects it. | Zina, Jana |
| TEAM-9 | Done | Remove or move with confirmation. Open tasks go to the teammate with the lightest workload, finished work stays credited, the team is notified. | Jana (built by Zina) |
| TEAM-10 | Done | Locks, removals, moves, merges and splits warn when a team drops below the minimum, without blocking. | Zina, Jana |
| TEAM-11 | Done | Move, swap, change leader, rename, merge or split, each confirmed and audit-logged. A team that already submitted work can't be merged away. | Jana (built by Zina) |
| TEAM-12 | Done | Invite by email or username with expiry, join code and link, join requests, remove members. Leadership transfer isn't built. | Zina |
| TEAM-13 | Done | Invitation statuses with clear messages for expired and cancelled ones. | Zina |
| TEAM-14 | Missing | Dropping a course isn't handled like a removal. | Habiba, Jana |

## Tasks and blockers

| ID | Status | Where, or what is missing | Owner |
| --- | --- | --- | --- |
| TSK-1 to TSK-9 | Done | Tasks live in the database: official tasks from the professor or a full-review TA, sub-tasks from the leader, own tasks in independent projects; title, description, assignee, due date, priority and files; four columns with Changes requested, Blocked and Overdue flags; only reviewers mark official work done; status history; overdue reminders with no penalty (`tasks:overdue`); comments with @mentions; My Tasks and the Team Board. | Jana (built by Zina) |
| TSK-10 | Done | Students report Technical, Academic, Team, Resources or Other blockers (20 to 2,000 characters). TAs and the professor, or the independent leader, acknowledge, answer, resolve or reopen them. | Jana, Habiba (built by Zina) |

## Submissions, review and grades

| ID | Status | Where, or what is missing | Owner |
| --- | --- | --- | --- |
| SUB-1 | Done | Only the academic team leader submits. | Zina, Nadine |
| SUB-2 | Done | Resubmit before the deadline; every version kept with submitter and time; success only after storage is checked. | Zina, Nadine |
| SUB-3 | Done | After the deadline a team without a submission can hand in once, marked Late with no penalty. Changing a version after the deadline waits on DEC-02. | Zina, Nadine |
| SUB-4 | Done | The six statuses. | Nadine |
| SUB-5 | Done | Review queue sorted by deadline with filters; professor and TAs notified. | Nadine |
| SUB-6 | Done | Professor review, drafts, rubric, final grade. | Nadine |
| SUB-7 | Done | The TA review page shows every version and writes feedback through `/ta/submissions/{id}/review`, with no grade fields. | Habiba, Nadine (built by Zina) |
| SUB-8 | Done | The professor's decision is final. | Nadine |
| SUB-9 | Done | Team grade, optional individual adjustment with reason, locked once released. | Nadine, Zina |
| SUB-10 | Done | Grade disputes are by email, outside the app. | â€” |
| SUB-11 | Done | The team is notified of feedback and status changes. | Nadine |

## Deadlines, communication and files

| ID | Status | Where, or what is missing | Owner |
| --- | --- | --- | --- |
| DLN-1 | Done | Whole-team extensions entered by the professor. | Nadine |
| DLN-2 | Done | Original dates kept; extended date shown everywhere; team notified. | Nadine, Zina |
| DLN-3 | Done | Reminders 3 days and 1 day before, which the professor can turn off. | Nadine |
| DLN-4 | Partial | Calendar data and a downloadable calendar file exist. There's no calendar page in the app, and no personal reminders. | Zina, Nadine |
| DLN-5 | Done | Each team has a project chat shared with its TAs and professor, plus professor broadcasts. Task comments are on each task. There are no private messages. | Jana (built by Zina) |
| DLN-6 | Done | The Notifications page lists the stored notifications and Admin announcements, links to each item, and saves read and dismiss. | Raghad (built by Zina) |
| DLN-7 | Done | 25 MB, many types, every version kept, the draft is kept after a failed upload. | Zina, Nadine |

## Teaching assistants

| ID | Status | Where, or what is missing | Owner |
| --- | --- | --- | --- |
| TA-1 | Done | The TA dashboard shows assigned projects, teams, the review queue, blockers, issues, notifications and an empty state, all from the database. | Habiba (built by Zina) |
| TA-2 | Done | TAs see only projects they're assigned to, also by direct URL. | Habiba, Nadine |
| TA-3 | Done | The TA dashboard lists deadlines in the next 7 days and missed ones from the last 14, with extensions applied. | Habiba (built by Zina) |
| TA-4 | Done | TAs write in the project chat of their assigned teams. | Jana (built by Zina) |
| TA-5 | Done | The Issues page saves reports with project, team, description and date; the professor sets the status on Professor Teams and the TA sees it. | Habiba (built by Zina) |
| TA-6 | Done | Comment-only or full review checked on every action; removing access is immediate. | Habiba, Nadine |
| TA-7 | Done | A full-review TA creates official tasks on a team's board, which students see. The Tasks page lists open work, review first. | Habiba, Jana (built by Zina) |

## Risk and contribution

| ID | Status | Where, or what is missing | Owner |
| --- | --- | --- | --- |
| RSK-1 | Partial | Logistic regression with reasons and fixed bands. No reviewed training data was supplied, so it reports "unavailable" until a model is approved. | Nadine |
| RSK-2 | Done | Alerts go only to the project's people. | Nadine |
| RSK-3 | Done | Completed tasks, uploads and comments, never a grade. GitHub evidence (Should) isn't built. | Nadine |
| RSK-4 | Missing (Could) | â€” | â€” |

## Administration and dashboards

| ID | Status | Where, or what is missing | Owner |
| --- | --- | --- | --- |
| ADM-1 | Done | Student and staff CSV import with preview and conflicts; imported students go on their course roster. | Habiba |
| ADM-2 | Done | Deactivation and project records; deletion follows PRJ-8 and DEC-01. | Habiba |
| ADM-3 | Done | Semesters, courses, offerings, ownership transfer. | Habiba |
| ADM-4 | Missing | The Admin's project views aren't audit-logged. | Habiba |
| DSH-1 | Done | Student Dashboard. | Zina |
| DSH-2 | Done | One role-based navbar; restricted pages show the access-denied page. | Zina |
| DSH-3 | Partial | Done on Zina's and Nadine's pages; pages on sample data have no real loading or error states. | All |
| DSH-4 | Done | Generic access-denied page with a link to report a problem. | Zina |

## Non-functional requirements

| ID | Status | Notes |
| --- | --- | --- |
| NFR-19, SR-1 | Done | bcrypt, at least 8 characters. |
| NFR-20 | Done | Five wrong passwords for one email pause sign-in for five minutes. |
| NFR-21 | Missing (Should) | Two-factor sign-in for Admins. |
| NFR-22, DR-3 | Done | Audit log entries can't be edited or deleted. |
| NFR-23 | Partial | HTTP-only cookies, regenerated at sign-in. Set `SESSION_SECURE_COOKIE=true` on the hosted server. |
| NFR-24, IR-8 | Hosting | HTTPS is the host's job; local development uses HTTP. |
| NFR-26, SR-3 | Done | Blade escaping, query bindings, CSRF on every form, server validation. |
| NFR-27 | Done | Sign-in, sign-up, password reset and uploads are rate-limited. |
| NFR-30 | Done | Submissions, reviews, extensions, team changes and the lock run in transactions. |
| NFR-31, NFR-32 | Hosting | Backups and restore tests need the hosted server. |
| NFR-35 | Done | Notifications are queued and retried; run `php artisan queue:work`. |
| NFR-41 | Done | Profile's reduce-motion setting and the system setting. |
| NFR-42 | Done | Help is in the navbar on every page. |
| NFR-43 | Partial | Student Dashboard, Milestones, Team, Profile and the access-denied page fit 360 px. Other pages weren't checked. |
| NFR-48, IR-3 | Not tested | The app targets MySQL 8 or MariaDB; all tests ran on SQLite. |
| NFR-59 | Done | `teams:lock`, `academic:remind`, `academic:refresh-risk` are scheduled; run `php artisan schedule:work`. |
| NFR-60, NFR-61 | Missing (Should, Could) | Text isn't in language files yet, so there's no Arabic. |
| NFR-62 | Done | The Profile's date and time format; times in the app's time zone. |

Performance targets (NFR-1, NFR-11 to NFR-18) haven't been measured; section 7.9 says the team agrees the measurement
setup first.

## Decisions still open

DEC-01 (permanent deletion), DEC-02 (resubmission after the deadline), DEC-03 (who sees other teams' risk and
contribution), DEC-04 (several projects in one course), DEC-05 (TA invitation context), DEC-07 (risk weights), DEC-08
(MariaDB), DEC-09 (Replay), DEC-10 (retention). PROF-3 is decided: the Admin imports accounts, the professor picks each project's students.
