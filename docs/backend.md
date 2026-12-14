# Backend for Zina's pages

Student Dashboard, Milestones, Student Team, Professor Dashboard and Profile now read and write the database.
Home and Help already did (`problem_reports`). Nothing on these pages is kept in the session any more, except
the dev role switcher's choice.

## Set up

```
php artisan migrate
php artisan db:seed
```

`db:seed` only adds the sample people and projects when demo accounts are on (any environment except production).
Sign in with a demo account (`student@demo.milestone.test`, password `demo1234`), or with nobody signed in the
demo account for the current role stands in.

The pages measure "now" from `config('demo.clock')` (Oct 13 2026) while demo accounts are on, so the seeded
deadlines stay ahead. Set `DEMO_CLOCK=` (empty) in `.env` to use the real time.

## Tables

One migration, `2026_12_14_000000_create_team_and_submission_tables.php`:

| Table | What it holds | SRS |
| --- | --- | --- |
| `course_enrollments` | Students on a course roster | FR-28 |
| `team_members` | Who is on which team, the leader, joined and left dates | FR-39, 8.1 |
| `team_requests` | Requests between two students of an academic project | FR-35–37 |
| `leave_requests` | A student's request to leave, decided by the professor | FR-42 |
| `project_invitations` | Independent-project invitations, expiring after 7 days | FR-46–47 |
| `join_requests` | Requests made with a project's join code | FR-46 |
| `submissions`, `submission_versions`, `submission_files` | Each team's work per milestone, every version, files as bytes | FR-59–62, FR-76 |
| `submission_events`, `submission_feedback` | Status history and reviewer feedback | FR-55, FR-64 |
| `grades` | Released team grades with rubric scores | FR-67 |
| `tasks` | Tasks the dashboards list (a minimal table Jana's Tasks page can build on) | FR-52–53 |

It also adds `student_id`, `program`, `department` and `preferences` to `users`, `join_code` to `projects` and
`leader_assigned_by` to `teams`.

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

## Still open

- Risk on the Professor Dashboard shows "not enough data" until Nadine's Risk Radar stores estimates.
- TA course assignments have no table yet, so a TA's Profile doesn't list courses.
- Notifications for these actions are marked `TODO(Raghad)` where they should be sent.
