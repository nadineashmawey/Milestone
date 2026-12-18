# Nadine's Phase II backend

Branch: `phase1-nadine-copy`. Replay is excluded. The SDD will be prepared after implementation review; this file records the implemented design and integration boundaries.

## Pages and records

| Page | Backend behavior |
| --- | --- |
| Courses | Authenticated course membership, persisted roster and team counts, owned projects, protected CSV roster export. Professors do not import rosters. |
| Create Project | Validated wizard, course allowance capped at three, eligible roster selections, explicit project-level TA permissions, protected PDF brief, transactional publish, idempotent creation, saved drafts, confirmed published edits, audit history and queued notifications. |
| Submissions | Deadline-sorted queue and filters, protected files and version history, saved review drafts, feedback and resubmission decisions, scaled rubric scores, optional individual adjustments with reasons, stale-write rejection, final grade release and locking. |
| Extensions | Email reference and reason, confirmed whole-team extension, semester validation, stale-deadline detection, preserved original/previous/new dates, calendar data and reminder updates, queued notifications and CSV history. No student extension-request workflow. |
| Risk Radar | Database task signals, local Python logistic-regression HTTP boundary, explicit unavailable/insufficient-data states, timestamps and model version, separate contribution counts, scoped high-risk alerts and CSV export. |

Historical academic work is retained. A finalized grade cannot be edited or resubmitted. Published milestone identities and original deadlines are preserved; use the Extensions page for approved team deadline changes. The wizard can edit the remaining published settings with confirmation and notifications. Grading structure is protected after any grade is finalized.

## Local setup

1. Start MySQL 8 (the SRS rules out MariaDB, NFR-38; XAMPP ships MariaDB, so install MySQL itself) and set `DB_CONNECTION=mysql`.
2. Create `milestone` with `utf8mb4`. The local `.env` uses `127.0.0.1:3306`, database `milestone`, user `root`, and the requested empty password. `.env` is ignored by Git.
3. Install Composer and npm dependencies if needed. Run `php artisan migrate` and `npm run build`.
4. For fictional local accounts, run `php artisan db:seed`. To add a small, persistent Phase II demonstration team, run `php artisan db:seed --class=PhaseTwoDemoSeeder`. The latter is local-only and preserves existing records on repeat runs.
5. Use `QUEUE_CONNECTION=database`, `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`, and an appropriate `MAIL_FROM_ADDRESS`.
6. Set a randomly generated `RISK_API_TOKEN` and `RISK_API_URL=http://127.0.0.1:8765`. Pass the same token to the Python server through its environment. Never commit the token.
7. With Python, PHP and Mailpit installed, run `scripts/start-phase2.ps1`, supplying `-Python`, `-Php` and `-Mailpit` paths when they are not on PATH or in the local tools directory. It starts the web server, queue worker, scheduler, Mailpit and loopback-only risk server. Logs are under ignored `.runtime/phase2`.

Local addresses:

- Application: `http://127.0.0.1:8001/sign-in`
- Mailpit: `http://127.0.0.1:8025`
- Student upload integration: `/student/milestone-submissions`
- Persisted academic notifications: `/academic-updates`
- Professor calendar read model: `/professor/calendar-data`

Demo professor: `professor@demo.milestone.test`. Demo team leader: `student@demo.milestone.test`. Demo password: `demo1234`. These are fictional local-only accounts, not university records.

For full-size uploads, PHP needs `upload_max_filesize=25M` and enough `post_max_size` for the allowed batch of ten files; the start script uses `270M`. MySQL needs `max_allowed_packet` of at least `64M`. This session sets the global value; add `max_allowed_packet=64M` to the `[mysqld]` section of MySQL's configuration and restart it. `attachments.content` is a `LONGBLOB`; binary data is never published from the public filesystem. List pages select file metadata without loading binary contents.

## Free risk component

`risk_service/server.py` uses only Python's standard library. It listens on loopback and requires the shared bearer token. Laravel sends only the five approved task signals: overdue tasks, remaining days, unresolved blockers, progress and recent activity. It does not send student names, messages, grades or files.

`risk_service/train.py` fits regularized logistic regression using labelled CSV data. Both CSVs must contain:

```csv
case_id,overdue_tasks,remaining_days,unresolved_blockers,progress,recent_activity,missed
```

`missed` is the eventual observed outcome, 0 or 1. Features must be measured before the outcome. `progress` is between 0 and 1. Counts are nonnegative. Use disjoint training/held-out case IDs, both outcome classes, and at least 20 cases per split; the minimum is an input guard, not evidence of adequate statistical power. Group repeated observations from the same team/project together to avoid leakage.

```powershell
python risk_service/train.py risk_service/data/training.csv risk_service/data/validation.csv
```

Training writes `model.json` with data hashes and held-out accuracy, Brier score and observed outcome rate in each probability band. Review provenance, leakage, class balance and the 30%/60% bands before explicitly setting `approved_for_demo` to true. Models and private CSVs are ignored by Git. No reviewed dataset was supplied, so no approved model is installed. The service truthfully returns `unavailable` until one exists. Synthetic fixtures in the unit tests are algorithm tests only and are never served as predictions.

The SRS's separate student assistant uses local Ollama/Qwen3 and Chroma. It is not one of Nadine's five assigned pages and has not been implemented here. Risk Radar does not need a paid LLM API.

## Shared integration contracts

- Admin imports must write `course_user` with `student`, `ta` or `professor` roles. The owning professor column is retained for compatibility; additional professors use the pivot. Admin owns course/semester management and account-role assignment.
- Project roster and TA access are stored in `project_user`: `student`, `comment` or `review`. TA access requires both current course assignment and explicit project permission. Removing course assignment immediately removes access through these endpoints.
- Team management must persist `teams.leader_id` and current membership in `team_user`. The existing prototype team UI is owned by another teammate; its session fixtures are not real membership.
- Task integration must write `tasks` and `task_comments`. Task statuses are `to_do`, `in_progress`, `in_review`, `done`; `blocked` is separate. Risk activity means task updates within seven days, not a combined contribution score. The old task-page session fixtures are not counted as database evidence.
- `POST /student/milestone-submissions` accepts `team_id`, `milestone_id`, optional `note`, `files[]` and/or `links[]`. It checks current leadership, membership, project type, deadline and grade lock on every request. Each successful transaction creates one immutable version and database attachments.
- `POST /ta/submissions/{submission}/review` accepts `revision`, `version_id`, `action` and `feedback`. Comment-only TAs can save drafts/comments; full-review TAs can record `reviewed`. Neither may send scores, adjustments or final grades. This is an integration endpoint for the TA owner's UI.
- Queue jobs deliver `AcademicUpdate` through Laravel database notifications and Mailpit. The shared notification owner's final UI/preferences can consume these records. `/academic-updates` provides working read/mark-read behavior now. No delivery goes to a real external inbox in the local setup.
- `/professor/calendar-data` resolves current team deadlines from the same service used by submissions and reminders. Calendar UI integration belongs with the shared milestone/calendar work.
- CSV is the implemented export format; the SRS permits PDF or CSV. The existing visual Risk Radar simulator and combined activity scores are not retained as real model output.

## Design notes for the later SDD

The application follows Laravel MVC. Controllers validate HTTP requests and select authorized data. `SubmissionService`, `ReviewService` and `DeadlineService` own transactions and business rules. `RiskService` is an adapter around the local Python API. `AcademicNotifications` selects scoped recipients; Laravel's queued notification mechanism separates persistence from email delivery. These are the actual implemented participants; do not add unused patterns to the SDD.

Important relationships: Course–Project (1:N), Project–Milestone (1:N), Project–Team (1:N), User–Course/Project/Team (M:N), Team–Milestone deadline (unique pair), Team–Milestone submission (unique pair), Submission–Version (1:N), Version–Attachment (1:N), Submission–Review (1:N), Team–Task (1:N), Task–Comment (1:N). Every review identifies the exact version and reviewer. Deadline changes retain actor, reason, email reference and original/previous/new timestamps. Grade/status decisions are audit logged. Application-level audit edits/deletes are prohibited.

Useful sequence diagrams are UC-02 publish, UC-04 versioned upload, UC-06 finalize grade and UC-09 extend deadline. Use actual model/operation names above. Academic deletion is intentionally not exposed from these pages; it belongs to the Admin retention workflow.

## Requirement and test traceability

| SRS | Automated evidence in `AcademicWorkflowTest` (and existing wizard tests) |
| --- | --- |
| FR-08, NFR-59 | Real login on all five pages, unrelated professor/student denied, TA course and project permissions, protected exports and notification ownership |
| FR-12, FR-16, FR-27–30 | `CreateProjectTest`: wizard validation, persisted project structure, roster validation and course allowance |
| FR-59–61, FR-76, NFR-55/61 | Leader uploads, unlimited versions, binary round trip, post-deadline rejection, extension reopening, storage-failure rollback, invalid file rejection |
| FR-63–67 | Live queue/review rendering, stale reviews, rubric scaling, bounded adjustments, TA grading denial, finalized-grade locks |
| FR-70–72 | Isolated team deadline, preserved history, stale/invalid/unauthorized changes, idempotent effective-deadline reminders |
| FR-71/73 | Calendar reads the effective extended deadline |
| FR-84–86, FR-102 | Missing data skips inference; successful HTTP response supplies a labelled estimate; outage clears probability; unrelated professor denied; Python tests cover bands and training mechanics |
| FR-94, NFR-24 | Live empty states, validation messages and malformed-array input handling |

Commands:

```powershell
php artisan test --compact
php vendor/bin/pint --dirty --test
python -m unittest discover -s risk_service
```

The MySQL configuration runs only the workflow suite against the separate database `milestone_backend_test`, never the application database. Create it first, then run:

```powershell
php vendor/phpunit/phpunit/phpunit --configuration phpunit.mysql.xml
```

## Acceptance still requiring team work or supplied evidence

- Train and review the risk model using labelled outcomes; validate the probability bands and class-wide runtime on the final workload. No predictive accuracy is claimed yet.
- Connect the other owners' Admin import, team, task, TA review, notification/preferences and calendar UIs to the persistent contracts above. Their Phase I session fixtures remain outside this change.
- Complete the separate student assistant, its local ingestion and the SRS's 50-question evaluation with its owner.
- Whole-system HTTPS, backup/restore and retention acceptance, login/reset requirements, load testing and shared notification preferences need the team-wide implementation and acceptance work. Passing this module's tests does not claim the complete website meets every SRS requirement.
- Browser visual verification could not be completed because the browser tool timed out. Authenticated HTTP checks and Blade rendering tests cover the five pages; perform the final desktop/mobile visual review before submission.
