<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Submission;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The people, teams, submissions, grades and tasks behind Student Dashboard, Milestones, Student Team and
 * Professor Dashboard. Runs after ProjectSeeder with the demo accounts only, so it never touches production.
 *
 * Aya Hassan (student@demo…) leads Team 1 on the Software Engineering Capstone and the independent Campus
 * Navigation App; Omar Khaled (independent@demo…) is on the independent project. The dates sit around the
 * demo clock (config/demo.php, Oct 13 2026).
 */
class TeamWorkSeeder extends Seeder
{
    /** @var array<string, User> */
    private array $people = [];

    public function run(): void
    {
        $lee = User::where('email', 'professor@demo.milestone.test')->first();
        $aya = User::where('email', 'student@demo.milestone.test')->first();
        $capstone = Project::where('title', 'Software Engineering Capstone')->first();
        if (! $lee || ! $aya || ! $capstone) {
            return;
        }
        if (Project::where('title', 'Campus Navigation App')->where('owner_id', $aya->id)->exists()) {
            return; // Already seeded. What people did since then stays; migrate:fresh --seed starts over.
        }

        $this->people = [
            'lee' => tap($lee)->update(['department' => 'Software Engineering']),
            'aya' => tap($aya)->update(['student_id' => '20230012', 'program' => 'Computer Science']),
            'omar' => User::where('email', 'independent@demo.milestone.test')->first(),
            'sara' => User::where('email', 'ta@demo.milestone.test')->first(),
        ];
        $password = Hash::make(config('demo.password'));
        foreach ([
            'malek' => ['Malek Mansour', '20230047'], 'nour' => ['Nour Saleh', '20230031'], 'salma' => ['Salma Nabil', '20230058'],
            'dina' => ['Dina Nasser', '20230064'], 'karim' => ['Karim Saleh', '20230071'], 'laila' => ['Laila Fawzy', '20230083'],
            'ziad' => ['Ziad Amr', '20230090'], 'mariam' => ['Mariam Adel', '20230102'], 'tarek' => ['Tarek Hosny', '20230115'],
            'yasmin' => ['Yasmin Fathy', '20230121'], 'rana' => ['Rana Samir', '20230136'], 'hany' => ['Hany Wael', '20230140'],
        ] as $key => [$name, $studentId]) {
            [$first, $last] = explode(' ', $name, 2);
            $this->people[$key] = User::updateOrCreate(['email' => Str::lower($first.'.'.$last).'@university.edu'], [
                'name' => $name, 'first_name' => $first, 'last_name' => $last, 'student_id' => $studentId, 'program' => 'Computer Science',
                'role' => 'Student', 'project_type' => 'miu', 'status' => 'active', 'password' => $password,
            ]);
        }

        $this->rosters();
        $this->capstone($capstone);
        $this->databaseSystems();
        $this->campusNavigation();
        $this->completedProjects();
        $this->activity($capstone);
    }

    private function p(string $key): User
    {
        return $this->people[$key];
    }

    private function rosters(): void
    {
        $rosters = [
            'CS 490' => ['aya', 'malek', 'nour', 'dina', 'karim', 'laila', 'ziad', 'mariam', 'tarek', 'yasmin', 'rana', 'hany'],
            'CS 342' => ['salma', 'nour', 'tarek', 'hany'],
        ];
        foreach ($rosters as $code => $keys) {
            $course = Course::where('code', $code)->first();
            foreach ($keys as $key) {
                $course->members()->syncWithoutDetaching([$this->p($key)->id => ['role' => 'student']]);
            }
            // Sara assists both courses, with full review permission on their projects.
            $course->members()->syncWithoutDetaching([$this->p('sara')->id => ['role' => 'ta'], $this->p('lee')->id => ['role' => 'professor']]);
            foreach ($course->projects as $project) {
                $project->participants()->syncWithoutDetaching([$this->p('sara')->id => ['permission' => 'review']]);
            }
        }
    }

    /**
     * @param  list<string>  $keys  the first one leads
     */
    private function fillTeam(Team $team, array $keys, string $joined, ?User $assignedBy = null): void
    {
        $team->update(['leader_id' => $this->p($keys[0])->id, 'leader_assigned_by' => $assignedBy?->id]);
        foreach ($keys as $key) {
            $team->members()->attach($this->p($key)->id, ['created_at' => $joined, 'updated_at' => $joined]);
        }
    }

    private function capstone(Project $capstone): void
    {
        $teams = $capstone->teams()->orderBy('id')->get()->keyBy('name');
        $this->fillTeam($teams['Team 1'], ['aya', 'malek', 'nour'], '2026-09-06 10:00', $this->p('lee'));
        $this->fillTeam($teams['Team 2'], ['laila', 'ziad', 'mariam'], '2026-09-08 12:00', $this->p('lee'));
        $this->fillTeam($teams['Team 3'], ['tarek', 'yasmin', 'rana'], '2026-09-09 15:00', $this->p('sara'));
        // Below the minimum of 2, so the professor is warned (FR-44). Dina and Karim are still unassigned.
        $this->fillTeam($teams['Team 4'], ['hany'], '2026-09-10 09:00', $this->p('lee'));

        // Requests that were still pending at the deadline were cancelled (FR-37).
        foreach ([['dina', 'aya', '2026-09-08'], ['karim', 'aya', '2026-09-08'], ['aya', 'laila', '2026-09-07'], ['aya', 'ziad', '2026-09-07'], ['aya', 'mariam', '2026-09-08']] as [$from, $to, $sent]) {
            $request = $capstone->teamRequests()->create(['sender_id' => $this->p($from)->id, 'recipient_id' => $this->p($to)->id, 'status' => 'cancelled', 'responded_at' => '2026-09-11 17:00']);
            $request->forceFill(['created_at' => $sent.' 18:00'])->save();
        }

        [$m1, $m2] = [$capstone->milestones[0], $capstone->milestones[1]];
        $m1->update(['description' => 'Describe the problem, the people it affects, and a first release your team can build this semester.']);
        $m2->update(['description' => 'Document your system architecture, data model and interface design, and explain the trade-offs your team chose. Reviewers read the document and the presentation together, so keep the two consistent.']);

        // M1: graded and locked. 41 of 50 rubric points, scaled to the milestone's share of the total grade.
        $scores = $capstone->criteria()->orderBy('position')->pluck('id')->combine([9, 16, 8, 8])->all();
        $this->submission($teams['Team 1'], $m1, 'aya', '2026-09-24 17:12', [['Document', 'team1-proposal.pdf']], [
            ['sara', 'reviewed', '2026-09-28 10:30', null],
            ['lee', 'finalize', '2026-10-02 12:00', 'Strong foundation and a clear user need. Narrow the first release and make testing ownership explicit.'],
        ], 8.2, $scores);

        // M2: the active milestone, waiting for a resubmission.
        $this->submission($teams['Team 1'], $m2, 'aya', '2026-10-09 15:40', [['Document', 'team1-design-v1.pdf'], ['Presentation', 'team1-design-v1.pptx']], [
            ['sara', 'reviewed', '2026-10-10 11:05', 'Strong architecture. Add cardinality labels to the ERD and name an owner for each testing phase.'],
            ['lee', 'resubmit', '2026-10-11 14:30', 'I agree with Sara. Resubmit with those two changes before the deadline; the rest is ready.'],
        ]);

        // Team 2 is waiting for review.
        $this->submission($teams['Team 2'], $m2, 'laila', '2026-10-12 16:20', [['Document', 'team2-design.pdf'], ['Presentation', 'team2-design.pptx']]);

        $team1 = $teams['Team 1']->id;
        foreach ([
            ['aya', 'Research summary', '2026-10-11 17:00', 'high', 'in_progress', null],
            ['aya', 'Upload design document', '2026-10-18 17:00', 'medium', 'to_do', null],
            ['aya', 'Submit API implementation', '2026-10-20 17:00', 'high', 'to_do', null],
            ['malek', 'API contract', '2026-10-14 17:00', 'medium', 'in_review', null],
            ['nour', 'User interviews', '2026-10-09 17:00', 'medium', 'done', null],
            ['nour', 'ERD cardinality labels', '2026-10-16 17:00', 'high', 'in_progress', null],
        ] as [$who, $title, $due, $priority, $status, $blocked]) {
            // Official tasks from Professor Lee (FR-49).
            Task::create(['team_id' => $team1, 'assignee_id' => $this->p($who)->id, 'title' => $title, 'due_at' => $due, 'priority' => $priority, 'status' => $status, 'blocked' => $blocked !== null, 'blocked_reason' => $blocked, 'official' => true, 'created_by' => $this->p('lee')->id, 'completed_at' => $status === 'done' ? $due : null]);
        }
    }

    private function databaseSystems(): void
    {
        $project = Project::where('title', 'Database Systems')->first();
        if (! $project) {
            return;
        }
        $team = $project->teams()->where('name', 'Team 3')->first();
        $this->fillTeam($team, ['salma', 'nour', 'tarek'], '2026-09-12 10:00', $this->p('lee'));
        $this->fillTeam($project->teams()->where('name', 'Team 1')->first(), ['hany'], '2026-09-12 10:00', $this->p('lee'));

        $this->submission($team, $project->milestones[1], 'salma', '2026-10-13 08:18', [['Document', 'team3-design.pdf'], ['Images', 'team3-erd.png']]);
    }

    private function campusNavigation(): void
    {
        $aya = $this->p('aya');
        $project = Project::updateOrCreate(['title' => 'Campus Navigation App', 'owner_id' => $aya->id], [
            'type' => 'independent', 'description' => 'An accessible indoor and outdoor map of campus, built by students for students.', 'status' => 'active', 'join_code' => 'CNA-7Q4K',
        ]);
        $project->forceFill(['created_at' => '2026-09-20 10:00'])->save();
        $team = $project->teams()->create(['name' => 'Project team']);
        $this->fillTeam($team, ['aya', 'malek', 'omar', 'salma'], '2026-10-02 10:00');

        foreach ([
            ['tarek.hosny@university.edu', 'cancelled', '2026-09-28', '2026-10-03', null],
            ['ziad.amr', 'expired', '2026-10-01', null, 'ziad'],
            ['layla.mostafa@university.edu', 'declined', '2026-09-30', '2026-10-05', null],
            ['omar.khaled', 'accepted', '2026-09-29', '2026-10-02', 'omar'],
            ['hana.youssef@university.edu', 'pending', '2026-10-13', null, null],
        ] as [$identifier, $status, $sent, $answered, $who]) {
            $invite = $project->invitations()->create([
                'invited_by' => $aya->id, 'invitee_id' => $who ? $this->p($who)->id : null, 'identifier' => $identifier, 'status' => $status,
                'expires_at' => \Carbon\CarbonImmutable::parse($sent.' 09:00')->addDays(7), 'responded_at' => $answered ? $answered.' 12:00' : null,
            ]);
            $invite->forceFill(['created_at' => $sent.' 09:00'])->save();
        }

        $request = $project->joinRequests()->create(['user_id' => $this->p('karim')->id, 'message' => 'I built the indoor maps for the library app last year and would love to help.']);
        $request->forceFill(['created_at' => '2026-10-12 19:30'])->save();

        foreach ([
            ['aya', 'Share interactive prototype', '2026-10-19 17:00', 'medium', 'to_do', 'Waiting on Wireframes (Salma Nabil)'],
            ['malek', 'Indoor map data', '2026-10-21 17:00', 'low', 'in_progress', null],
            ['omar', 'Accessible route options', '2026-10-16 17:00', 'medium', 'in_progress', null],
            ['omar', 'Usability test plan', '2026-10-22 17:00', 'low', 'to_do', null],
            ['salma', 'Wireframes', '2026-10-15 17:00', 'high', 'in_progress', null],
            ['aya', 'Pick a map library', '2026-09-30 17:00', 'medium', 'done', null],
            ['malek', 'Campus photo survey', '2026-10-05 17:00', 'low', 'done', null],
        ] as [$who, $title, $due, $priority, $status, $blocked]) {
            Task::create(['team_id' => $team->id, 'assignee_id' => $this->p($who)->id, 'title' => $title, 'due_at' => $due, 'priority' => $priority, 'status' => $status, 'blocked' => $blocked !== null, 'blocked_reason' => $blocked, 'created_by' => $aya->id, 'completed_at' => $status === 'done' ? $due : null]);
        }
    }

    /**
     * Aya's finished work: a graded course project from spring and an independent one from the summer.
     */
    private function completedProjects(): void
    {
        // Taught by another professor, so Professor Lee's own pages keep exactly their three projects.
        $lee = User::updateOrCreate(['email' => 'mona.farid@university.edu'], [
            'name' => 'Dr. Mona Farid', 'first_name' => 'Mona', 'last_name' => 'Farid', 'role' => 'Professor', 'project_type' => 'miu',
            'status' => 'active', 'department' => 'Computer Science', 'password' => Hash::make(Str::random(32)),
        ]);
        $this->people['farid'] = $lee;
        $course = Course::updateOrCreate(['code' => 'CS 380'], [
            'professor_id' => $lee->id, 'name' => 'Human-Centered Design', 'semester' => 'Spring 2026', 'starts_on' => '2026-02-01', 'ends_on' => '2026-06-10', 'tone' => 'green',
        ]);
        $project = Project::updateOrCreate(['title' => 'Human-Centered Design Study', 'professor_id' => $lee->id], [
            'course_id' => $course->id, 'type' => 'academic', 'description' => 'Study how students plan their week, then design and test a better tool.',
            'total_grade' => 50, 'team_min' => 2, 'team_max' => 4, 'formation_deadline' => '2026-02-15', 'status' => 'archived', 'published_at' => '2026-02-02 09:00:00',
        ]);
        $milestone = $project->milestones()->create(['name' => 'Final Report', 'due_at' => '2026-05-30 17:00:00', 'deliverable_types' => ['file'], 'weight' => 100, 'points' => 50, 'position' => 0]);
        $team = $project->teams()->create(['name' => 'Team 2']);
        $this->fillTeam($team, ['aya', 'nour'], '2026-02-10 10:00', $lee);
        $this->submission($team, $milestone, 'aya', '2026-05-29 20:00', [['Document', 'final-report.pdf']], [['farid', 'finalize', '2026-06-08 10:00', null]], 47);

        $budget = Project::updateOrCreate(['title' => 'Student Budget Planner', 'owner_id' => $this->p('aya')->id], ['type' => 'independent', 'status' => 'archived', 'description' => 'A shared budget for flatmates.']);
        $budget->forceFill(['updated_at' => '2026-08-20 12:00'])->save();
        $this->fillTeam($budget->teams()->create(['name' => 'Project team']), ['aya'], '2026-06-15 10:00');
    }

    /**
     * A submission with one version (files stored as bytes) and its reviews.
     *
     * @param  list<array{0: string, 1: string}>  $files  label and file name
     * @param  list<array{0: string, 1: string, 2: string, 3: string|null}>  $reviews  who, action, when, feedback
     * @param  array<int, int>  $scores  rubric points by criterion, for the final review
     */
    private function submission(Team $team, Milestone $milestone, string $who, string $when, array $files, array $reviews = [], ?float $grade = null, array $scores = []): void
    {
        $submission = Submission::create(['team_id' => $team->id, 'milestone_id' => $milestone->id, 'status' => 'Submitted', 'revision' => 1 + count($reviews)]);
        $version = $submission->versions()->make(['number' => 1, 'submitter_id' => $this->p($who)->id, 'links' => []]);
        $version->forceFill(['created_at' => $when])->save();

        foreach ($files as [$label, $name]) {
            // A short sample stands in for the real upload.
            $content = "Sample file for the Milestone demo: {$name}\n";
            $version->attachments()->make([
                'project_id' => $team->project_id, 'uploader_id' => $this->p($who)->id, 'label' => $label, 'name' => $name,
                'mime' => 'application/octet-stream', 'size' => strlen($content), 'sha256' => hash('sha256', $content), 'content' => $content,
            ])->forceFill(['created_at' => $when])->save();
        }

        foreach ($reviews as [$reviewer, $action, $at, $feedback]) {
            $final = $action === 'finalize';
            $submission->reviews()->make([
                'submission_version_id' => $version->id, 'reviewer_id' => $this->p($reviewer)->id, 'action' => $action, 'feedback' => $feedback,
                'scores' => $final ? $scores : [], 'adjustments' => [], 'grade' => $final ? $grade : null,
            ])->forceFill(['created_at' => $at])->save();
            $submission->update(['status' => Submission::REVIEW_STATUSES[$action], 'grade' => $final ? $grade : null, 'finalized_at' => $final ? $at : null]);
        }
    }

    /**
     * What the professor's activity feed starts with.
     */
    private function activity(Project $capstone): void
    {
        $database = Project::where('title', 'Database Systems')->first();
        foreach ([
            ['nour', $capstone, 'Team 1', 'completed “User interviews”', '2026-10-13 07:00'],
            ['laila', $capstone, 'Team 2', 'submitted M2 Design Document, version 1', '2026-10-12 16:20'],
            ['salma', $database, 'Team 3', 'submitted M2 Design Document, version 1', '2026-10-13 08:18'],
            ['sara', $database, 'Team 3', 'drafted feedback on M2 Design Document', '2026-10-13 08:22'],
            ['malek', $capstone, 'Team 1', 'moved “API contract” to In Review', '2026-10-13 08:48'],
        ] as [$who, $project, $team, $text, $when]) {
            AuditLog::forceCreate([
                'actor_id' => $this->p($who)->id, 'action' => 'demo.activity', 'subject_type' => $project->getMorphClass(), 'subject_id' => $project->id,
                'details' => ['project_id' => $project->id, 'team' => $team, 'text' => $text], 'created_at' => $when,
            ]);
        }
    }
}
