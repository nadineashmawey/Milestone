<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Grade;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMember;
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
                CourseEnrollment::firstOrCreate(['course_id' => $course->id, 'user_id' => $this->p($key)->id]);
            }
        }
    }

    /**
     * @param  list<string>  $keys  the first one leads
     */
    private function fillTeam(Team $team, array $keys, string $joined, ?User $assignedBy = null): void
    {
        $team->update(['leader_assigned_by' => $assignedBy?->id]);
        foreach ($keys as $index => $key) {
            TeamMember::updateOrCreate(['team_id' => $team->id, 'user_id' => $this->p($key)->id], ['is_leader' => $index === 0, 'status' => 'active', 'joined_at' => $joined]);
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
        $capstone->teamRequests()->delete();
        foreach ([['dina', 'aya', '2026-09-08'], ['karim', 'aya', '2026-09-08'], ['aya', 'laila', '2026-09-07'], ['aya', 'ziad', '2026-09-07'], ['aya', 'mariam', '2026-09-08']] as [$from, $to, $sent]) {
            $request = $capstone->teamRequests()->create(['sender_id' => $this->p($from)->id, 'recipient_id' => $this->p($to)->id, 'status' => 'cancelled', 'responded_at' => '2026-09-11 17:00']);
            $request->forceFill(['created_at' => $sent.' 18:00'])->save();
        }

        [$m1, $m2] = [$capstone->milestones[0], $capstone->milestones[1]];
        $m1->update(['description' => 'Describe the problem, the people it affects, and a first release your team can build this semester.']);
        $m2->update(['description' => 'Document your system architecture, data model and interface design, and explain the trade-offs your team chose. Reviewers read the document and the presentation together, so keep the two consistent.']);

        // M1: graded and locked.
        $proposal = $this->submission($teams['Team 1'], $m1, 'graded', [
            ['aya', '2026-09-24 17:12', [['document', 'Document', 'team1-proposal.pdf', 1468006]], []],
        ], [
            ['submitted', 'aya', '2026-09-24 17:12', 'version 1'],
            ['ta_reviewed', 'sara', '2026-09-28 10:30', 'full review'],
            ['graded', 'lee', '2026-10-02 12:00', null],
        ], [
            ['lee', '2026-10-02 12:00', 'Strong foundation and a clear user need. Narrow the first release and make testing ownership explicit.'],
        ]);
        $criteria = $capstone->criteria()->orderBy('position')->get();
        Grade::create([
            'submission_id' => $proposal->id, 'score' => 41, 'out_of' => 50, 'released_by' => $this->p('lee')->id, 'released_at' => '2026-10-02 12:00', 'finalized' => true,
            'rubric' => $criteria->values()->map(fn ($criterion, $index) => ['criterion_id' => $criterion->id, 'score' => [9, 16, 8, 8][$index] ?? 0])->all(),
        ]);

        // M2: the active milestone, waiting for a resubmission.
        $this->submission($teams['Team 1'], $m2, 'needs_resubmission', [
            ['aya', '2026-10-09 15:40', [['document', 'Document', 'team1-design-v1.pdf', 2202010], ['presentation', 'Presentation', 'team1-design-v1.pptx', 6710886]], []],
        ], [
            ['submitted', 'aya', '2026-10-09 15:40', 'version 1'],
            ['ta_reviewed', 'sara', '2026-10-10 11:05', 'full review'],
            ['needs_resubmission', 'lee', '2026-10-11 14:30', null],
        ], [
            ['sara', '2026-10-10 11:05', 'Strong architecture. Add cardinality labels to the ERD and name an owner for each testing phase.'],
            ['lee', '2026-10-11 14:30', 'I agree with Sara. Resubmit with those two changes before the deadline; the rest is ready.'],
        ]);

        // Team 2 is waiting for review.
        $this->submission($teams['Team 2'], $m2, 'submitted', [
            ['laila', '2026-10-12 16:20', [['document', 'Document', 'team2-design.pdf', 1887436], ['presentation', 'Presentation', 'team2-design.pptx', 5033164]], []],
        ], [['submitted', 'laila', '2026-10-12 16:20', 'version 1']], []);

        $capstone->tasks()->delete();
        $team1 = $teams['Team 1']->id;
        foreach ([
            ['aya', 'Research summary', '2026-10-11 17:00', 'high', 'in_progress', null],
            ['aya', 'Upload design document', '2026-10-18 17:00', 'medium', 'todo', null],
            ['aya', 'Submit API implementation', '2026-10-20 17:00', 'high', 'todo', null],
            ['malek', 'API contract', '2026-10-14 17:00', 'medium', 'in_review', null],
            ['nour', 'User interviews', '2026-10-09 17:00', 'medium', 'done', null],
            ['nour', 'ERD cardinality labels', '2026-10-16 17:00', 'high', 'in_progress', null],
        ] as [$who, $title, $due, $priority, $status, $blocked]) {
            Task::create(['project_id' => $capstone->id, 'team_id' => $team1, 'assignee_id' => $this->p($who)->id, 'title' => $title, 'due_at' => $due, 'priority' => $priority, 'status' => $status, 'blocked_reason' => $blocked]);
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

        $this->submission($team, $project->milestones[1], 'submitted', [
            ['salma', '2026-10-13 08:18', [['document', 'Document', 'team3-design.pdf', 1572864], ['images', 'Images', 'team3-erd.png', 838861]], []],
        ], [['submitted', 'salma', '2026-10-13 08:18', 'version 1']], []);
    }

    private function campusNavigation(): void
    {
        $aya = $this->p('aya');
        $project = Project::updateOrCreate(['title' => 'Campus Navigation App', 'owner_id' => $aya->id], [
            'type' => 'independent', 'description' => 'An accessible indoor and outdoor map of campus, built by students for students.', 'status' => 'active', 'join_code' => 'CNA-7Q4K',
        ]);
        $project->forceFill(['created_at' => '2026-09-20 10:00'])->save();
        $project->teams()->delete();
        $team = $project->teams()->create(['name' => 'Project team']);
        $this->fillTeam($team, ['aya', 'malek', 'omar', 'salma'], '2026-10-02 10:00');

        $project->invitations()->delete();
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

        $project->joinRequests()->delete();
        $request = $project->joinRequests()->create(['user_id' => $this->p('karim')->id, 'message' => 'I built the indoor maps for the library app last year and would love to help.']);
        $request->forceFill(['created_at' => '2026-10-12 19:30'])->save();

        $project->tasks()->delete();
        foreach ([
            ['aya', 'Share interactive prototype', '2026-10-19 17:00', 'medium', 'todo', 'Waiting on Wireframes (Salma Nabil)'],
            ['malek', 'Indoor map data', '2026-10-21 17:00', 'low', 'in_progress', null],
            ['omar', 'Accessible route options', '2026-10-16 17:00', 'medium', 'in_progress', null],
            ['omar', 'Usability test plan', '2026-10-22 17:00', 'low', 'todo', null],
            ['salma', 'Wireframes', '2026-10-15 17:00', 'high', 'in_progress', null],
            ['aya', 'Pick a map library', '2026-09-30 17:00', 'medium', 'done', null],
            ['malek', 'Campus photo survey', '2026-10-05 17:00', 'low', 'done', null],
        ] as [$who, $title, $due, $priority, $status, $blocked]) {
            Task::create(['project_id' => $project->id, 'team_id' => $team->id, 'assignee_id' => $this->p($who)->id, 'title' => $title, 'due_at' => $due, 'priority' => $priority, 'status' => $status, 'blocked_reason' => $blocked]);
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
        $project->milestones()->delete();
        $milestone = $project->milestones()->create(['name' => 'Final Report', 'due_at' => '2026-05-30 17:00:00', 'deliverable_types' => ['file'], 'weight' => 100, 'points' => 50, 'position' => 0]);
        $project->teams()->delete();
        $team = $project->teams()->create(['name' => 'Team 2']);
        $this->fillTeam($team, ['aya', 'nour'], '2026-02-10 10:00', $lee);
        $submission = $this->submission($team, $milestone, 'graded', [['aya', '2026-05-29 20:00', [['document', 'Document', 'final-report.pdf', 3145728]], []]], [
            ['submitted', 'aya', '2026-05-29 20:00', 'version 1'], ['graded', 'lee', '2026-06-08 10:00', null],
        ], []);
        Grade::create(['submission_id' => $submission->id, 'score' => 47, 'out_of' => 50, 'released_by' => $lee->id, 'released_at' => '2026-06-08 10:00', 'finalized' => true, 'rubric' => []]);

        $budget = Project::updateOrCreate(['title' => 'Student Budget Planner', 'owner_id' => $this->p('aya')->id], ['type' => 'independent', 'status' => 'archived', 'description' => 'A shared budget for flatmates.']);
        $budget->forceFill(['updated_at' => '2026-08-20 12:00'])->save();
        $budget->teams()->delete();
        $this->fillTeam($budget->teams()->create(['name' => 'Project team']), ['aya'], '2026-06-15 10:00');
    }

    /**
     * A submission with its versions (files stored as bytes), status history and feedback.
     *
     * @param  list<array{0: string, 1: string, 2: list<array{0: string, 1: string, 2: string, 3: int}>, 3: list<array{label: string, url: string}>}>  $versions
     * @param  list<array{0: string, 1: string, 2: string, 3: string|null}>  $events
     * @param  list<array{0: string, 1: string, 2: string}>  $feedback
     */
    private function submission(Team $team, Milestone $milestone, string $status, array $versions, array $events, array $feedback): Submission
    {
        Submission::where('team_id', $team->id)->where('milestone_id', $milestone->id)->delete();
        $submission = Submission::create(['team_id' => $team->id, 'milestone_id' => $milestone->id, 'status' => $status]);

        foreach ($versions as $number => [$who, $when, $files, $links]) {
            $version = $submission->versions()->create([
                'number' => $number + 1, 'submitter_id' => $this->p($who)->id, 'links' => $links, 'submitted_at' => $when,
                'is_late' => $milestone->due_at !== null && $milestone->due_at->lessThan($when),
            ]);
            foreach ($files as [$field, $label, $name]) {
                // A short sample stands in for the real upload.
                $content = "Sample file for the Milestone demo: {$name}\n";
                SubmissionFile::create([
                    'submission_version_id' => $version->id, 'deliverable' => $field, 'label' => $label, 'original_name' => $name,
                    'mime_type' => 'application/octet-stream', 'size' => strlen($content), 'sha256' => hash('sha256', $content), 'content' => $content,
                ]);
            }
        }

        foreach ($events as [$state, $who, $when, $note]) {
            $submission->events()->create(['status' => $state, 'actor_id' => $this->p($who)->id, 'created_at' => $when, 'note' => $note]);
        }
        foreach ($feedback as [$who, $when, $text]) {
            $submission->feedback()->create(['author_id' => $this->p($who)->id, 'created_at' => $when, 'body' => $text]);
        }

        return $submission;
    }

    /**
     * What the professor's activity feed starts with.
     */
    private function activity(Project $capstone): void
    {
        $database = Project::where('title', 'Database Systems')->first();
        AuditLog::where('action', 'like', 'demo.%')->delete();
        foreach ([
            ['nour', $capstone, 'Team 1', 'completed “User interviews”', '2026-10-13 07:00'],
            ['laila', $capstone, 'Team 2', 'submitted M2 Design Document, version 1', '2026-10-12 16:20'],
            ['salma', $database, 'Team 3', 'submitted M2 Design Document, version 1', '2026-10-13 08:18'],
            ['sara', $database, 'Team 3', 'drafted feedback on M2 Design Document', '2026-10-13 08:22'],
            ['malek', $capstone, 'Team 1', 'moved “API contract” to In Review', '2026-10-13 08:48'],
        ] as [$who, $project, $team, $text, $when]) {
            AuditLog::record($this->p($who), 'demo.activity', $project, ['project_id' => $project->id, 'team' => $team, 'text' => $text])
                ->forceFill(['created_at' => $when])->save();
        }
    }
}
