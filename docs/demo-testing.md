# Additional local demo scenarios

Run `php artisan db:seed --class=DemoTestingSeeder` after the normal demo accounts exist. This seeder runs only in local/testing environments with demo accounts enabled. It adds fictional scenarios rather than resetting the database or changing the five demo passwords. Existing named fixtures and their task edits are preserved on repeat runs.

All five configured demo accounts still use `demo1234`.

| Account | What to try |
| --- | --- |
| Student | **Demo: Campus Booking System** has graded proposal feedback and a design submission needing resubmission, with two downloadable file versions. **Demo: Library Database** has a submission waiting for review. **Demo: Team Formation Practice** has available teams. Ask the assistant about your new courses and projects. |
| Independent student | **Demo: Student Budget Planner** has a team, four task states, comments, a blocker and an outgoing invitation. **Demo: Campus Events Board** is completed/read-only. **Demo: Volunteer Hub** has an incoming invitation. Academic Milestones is hidden unless the student also has an active academic project. |
| Professor | Two new courses, four academic projects, multiple teams, review queues, rubric scores, graded records and a team-formation project. |
| TA | Assigned academic projects with Full review and Comment only permissions, submissions, tasks awaiting review, blockers and issue reports. |
| Admin | A testing semester and course offerings, additional fictional users, projects and problem reports in Open, In progress and Resolved states. |

The scenarios add **7 projects, 2 courses, 28 tasks and 8 submission records**, plus supporting teams, versions, files, comments, issues, invitations and in-app notifications. They do not fabricate GitHub activity or Risk Radar predictions.

Dates are relative to the day the fixtures are first created. For live testing, leave `DEMO_CLOCK=` empty in the local `.env`, then run `php artisan config:clear`, so display dates match deadline validation. This does not move existing project deadlines. Set the old fixed clock again only when deliberately demonstrating the older dated fixtures.

The automated suite pins its own demo clock in `phpunit.xml` for the original dated fixtures. The local `.env` clock therefore does not change those test expectations.

Run `php artisan assistant:sync` with the assistant worker running to index the new academic instructions. The personal account lists read the new course/project records immediately.
