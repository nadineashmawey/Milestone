# Backend for Zina's pages

Student Dashboard, Milestones, Student Team, Professor Dashboard and Profile now read and write the database.
Home and Help already did (`problem_reports`). Nothing on these pages is kept in the session any more, except
the dev role switcher's choice.

## Set up

1. Put the database settings in `.env` (never committed). For MySQL, start it (XAMPP, for example) and create an empty
   `milestone` database. SQLite works too: `DB_CONNECTION=sqlite`, without the other `DB_` lines.
2. Run:

```
composer install
npm install
npm run build
php artisan migrate --seed
```

If your database was made with the earlier `2026_12_14_000000_create_team_and_submission_tables` migration, run
`php artisan migrate:fresh --seed` once instead. It empties the database first, so only do it on your own machine.

The seeder only adds the sample people and projects when demo accounts are on (any environment except production), and
only once. Sign in with a demo account (`student@demo.milestone.test`, password `demo1234`), or with nobody signed in
the demo account for the current role stands in.

Notifications are queued, so `php artisan queue:work` has to be running for them to arrive. `docs/phase2-nadine.md`
covers the queue, Mailpit and the risk service.

These pages measure "now" from `config('demo.clock')` (Oct 13 2026) while demo accounts are on, so the seeded deadlines
stay ahead. Courses, Submissions, Extensions and Risk Radar use the real time. Set `DEMO_CLOCK=` (empty) in `.env` to
use the real time everywhere.

## Tables

The pages share Nadine's tables (`docs/phase2-nadine.md`): `course_user`, `project_user`, `team_user`, `teams.leader_id`,
`tasks`, `submissions`, `submission_versions`, `attachments`, `submission_reviews`, `team_deadlines`, `risk_estimates`
and `notifications`. So a version the leader submits here is the one the professor opens under Submissions, and a review,
extension or risk estimate saved there shows here.

`2026_12_18_000000_add_team_requests_and_submission_drafts.php` adds what only these pages need:

| Table | What it holds | SRS |
| --- | --- | --- |
| `team_requests` | Requests between two students of an academic project | FR-35–37 |
| `leave_requests` | A student's request to leave, decided by the professor | FR-42 |
| `project_invitations` | Independent-project invitations, expiring after 7 days | FR-46–47 |
| `join_requests` | Requests made with a project's join code | FR-46 |
| `submission_drafts`, `submission_draft_files` | Files waiting for the leader to confirm the submission | FR-60 |

It also adds `student_id`, `program`, `department` and `preferences` to `users`, `join_code` to `projects`,
`leader_assigned_by` to `teams`, `description`, `priority` and `blocked_reason` to `tasks`, and `label` to `attachments`.

## Code

| Page | Service (`app/Services`) |
| --- | --- |
| Student Dashboard | `StudentDashboard` |
| Milestones | `MilestoneSubmissions` |
| Student Team, `/join/{code}` | `TeamService` |
| Professor Dashboard | `ProfessorDashboard` (projects and deadlines come from `App\Support\ProfessorProjects`) |
| Profile | `ProfileService` |

`StudentProjects` finds the projects a student may open (team member, creator of an independent project, or on the
course roster) and describes them the same way on every page. `Activity` writes audit entries that also feed the
professor's activity feed. Every rule is checked on the server in the services and form requests; the pages show
the same reasons next to each control.

## Rules worth knowing

- A milestone is open until it has a released grade; later ones stay locked. Only the team leader submits, only
  before the deadline, and files are stored when the draft is saved. Submitting checks every stored file against its
  hash before the version counts as received.
- Allowed files: PDF, DOCX, XLSX, PPTX, TXT, CSV, PNG, JPG, JPEG, ZIP, up to 25 MB each. Downloads are always sent
  as attachments with `nosniff`, and only to members of the team that submitted them.
- Team requests close at the formation deadline (17:00 on that day); pending ones are cancelled then. Accepting a
  request puts both students on the same team, or on a new "Team N" when neither has one.
- Independent projects hold up to 10 people, counting pending invitations. The leader can't be removed. A removed
  member's open tasks become unassigned.

- A team's deadline is its extension when the professor gave one, on every page (`StudentProjects::due`).
- Grades are points of the milestone's share of the project's total grade. An individual adjustment is shown only to the
  student it belongs to. A reviewer's unsent draft is never shown.
- "Your next step" is the first thing waiting on the person; with nothing waiting, a student sees their nearest task or
  deadline.
- The welcome tour opens on a student's first visit. The Profile page can open it again.
- `/student/deadlines.ics` has the student's upcoming deadlines for Google Calendar, Outlook or Apple Calendar. It's a
  download: after an extension, download it again.
- Date format, time format, text size, contrast and motion from the Profile apply right after saving. Use
  `$date->display('M j · g:i A')` instead of `format()` on a page to follow the viewer's date and time format.

## Notifications

Submitting a version notifies the team, the professor and the project's TAs. Team requests, invitations, join requests,
removals and leave requests notify the person concerned. `AcademicUpdate` takes an optional Profile category
(`team_requests`, `feedback`, `deadlines`); with one, it only uses the channels the person left on.

## Still open

- Professor Teams (Jana) still works on session data, so a professor can't approve or decline a real leave request yet.
  `leave_requests.status` is ready for it.
- The Notifications page (Raghad) doesn't list the `notifications` table yet. `/academic-updates` does.
- Risk shows "not enough data" until Risk Radar has an approved model.
