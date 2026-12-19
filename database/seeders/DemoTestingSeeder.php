<?php

namespace Database\Seeders;

use App\Models\Attachment;
use App\Models\Blocker;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Milestone;
use App\Models\ProblemReport;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectMessage;
use App\Models\ProjectTaPermission;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Submission;
use App\Models\TaIssue;
use App\Models\Team;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use App\Services\CourseAccess;
use App\Support\DashboardRoute;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Add fictional testing scenarios without resetting existing projects, tasks or account credentials. */
class DemoTestingSeeder extends Seeder
{
    private array $people = [];

    private array $mates = [];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) || ! config('demo.enabled')) {
            return;
        }

        foreach (['student', 'independent', 'professor', 'ta', 'admin'] as $name) {
            $this->people[$name] = User::where('email', $name.'@demo.milestone.test')->firstOrFail();
        }
        $this->mates = [];
        DB::transaction(function () {
            foreach (['Lina', 'Youssef', 'Mariam', 'Karim'] as $index => $name) {
                $this->mates[] = User::firstOrCreate(['email' => 'testing.'.strtolower($name).'@demo.milestone.test'], [
                    'name' => $name.' Demo', 'first_name' => $name, 'last_name' => 'Demo',
                    'role' => 'Student', 'project_type' => 'miu', 'status' => 'active',
                    'password' => Hash::make(config('demo.password')),
                ]);
                if ($this->mates[$index]->wasRecentlyCreated) {
                    $this->mates[$index]->forceFill(['email_verified_at' => now()])->save();
                }
            }
            foreach (['Student', 'Professor', 'TA', 'Admin'] as $label) {
                Role::firstOrCreate(['name' => strtolower($label)], ['label' => $label]);
            }
            $software = $this->course('TEST SW101', 'Demo Software Engineering');
            $database = $this->course('TEST DB202', 'Demo Database Design');
            foreach ([
                [$software, ['title' => 'Demo: Campus Booking System', 'teams' => 2, 'permission' => 'full_review', 'state' => 'Needs resubmission']],
                [$database, ['title' => 'Demo: Library Database', 'teams' => 1, 'permission' => 'comment_only', 'state' => 'Submitted']],
                [$software, ['title' => 'Demo: Completed Web Project', 'teams' => 1, 'permission' => 'full_review', 'state' => 'Graded']],
                [$database, ['title' => 'Demo: Team Formation Practice', 'teams' => 0, 'permission' => 'full_review', 'state' => null]],
            ] as [$course, $scenario]) {
                $this->academic($course, $scenario);
            }
            foreach ([
                ['title' => 'Demo: Student Budget Planner', 'owner' => 'independent', 'status' => 'active'],
                ['title' => 'Demo: Campus Events Board', 'owner' => 'independent', 'status' => 'completed'],
                ['title' => 'Demo: Volunteer Hub', 'owner' => 'student', 'status' => 'active'],
            ] as $scenario) {
                $this->independent($scenario);
            }
            $this->sharedRecords();
        });
    }

    private function course(string $code, string $name): Course
    {
        $professor = $this->people['professor'];
        $course = Course::firstOrCreate(['code' => $code], [
            'name' => $name, 'professor_id' => $professor->id, 'semester' => 'Demo Testing Semester',
            'starts_on' => now()->subMonth(), 'ends_on' => now()->addMonths(4),
            'default_capacity' => 30, 'project_allowance' => 3, 'is_active' => true,
        ]);
        if ($course->wasRecentlyCreated) {
            $semester = Semester::firstOrCreate(['name' => 'Demo Testing Semester'], [
                'starts_on' => now()->subMonth(), 'ends_on' => now()->addMonths(4), 'status' => 'active',
            ]);
            $students = [$this->people['student']->id, ...array_map(fn ($mate) => $mate->id, array_slice($this->mates, 0, 3))];
            $course->members()->syncWithoutDetaching(array_fill_keys($students, ['role' => 'student']));
            $course->members()->syncWithoutDetaching([$professor->id => ['role' => 'professor'], $this->people['ta']->id => ['role' => 'ta']]);
            $course->eligibleProfessors()->attach($professor->id);
            $offering = CourseOffering::create(['course_id' => $course->id, 'semester_id' => $semester->id,
                'capacity' => 30, 'enrollment_count' => count($students), 'project_allowance' => 3, 'status' => 'active']);
            $offering->professors()->attach($professor->id);
            $offering->teachingAssistants()->attach($this->people['ta']->id, ['assigned_by' => $professor->id]);
        }

        return $course;
    }

    private function academic(Course $course, array $scenario): void
    {
        $professor = $this->people['professor'];
        $formation = $scenario['teams'] === 0;
        $completed = $scenario['state'] === 'Graded';
        $project = Project::firstOrCreate(['title' => $scenario['title'], 'professor_id' => $professor->id], [
            'course_id' => $course->id, 'type' => 'academic', 'status' => $completed ? 'completed' : 'active',
            'description' => 'Fictional testing project: build an accessible application, document its data model and validate its core workflows.',
            'goals' => ['Demonstrate validation and role permissions', 'Review versioned submissions and team feedback'],
            'total_grade' => 100, 'team_min' => 2, 'team_max' => 4,
            'formation_deadline' => $formation ? now()->addDays(7) : now()->subDays(14),
            'published_at' => now()->subDays(21), 'completed_at' => $completed ? now()->subDay() : null,
            'retention_until' => $completed ? now()->subDay()->addYear() : null,
            'settings' => $formation ? ['reminders' => true] : ['reminders' => true, 'teams_locked_for' => now()->subDays(14)->format('Y-m-d')],
        ]);
        if (! $project->wasRecentlyCreated) {
            return;
        }
        app(CourseAccess::class)->grantProjectTa($project, $this->people['ta']->id, $scenario['permission']);
        ProjectTaPermission::create(['project_id' => $project->id, 'ta_id' => $this->people['ta']->id,
            'permission' => $scenario['permission'], 'assigned_by' => $professor->id]);
        foreach ([['Technical quality', 50], ['Documentation and testing', 50]] as $position => [$name, $points]) {
            $project->criteria()->create(['name' => $name, 'max_points' => $points, 'position' => $position]);
        }
        foreach ([['Proposal', 30, $formation ? 14 : -7], ['Design and implementation', 70, $formation ? 21 : ($completed ? -2 : 7)]] as $position => [$name, $weight, $days]) {
            $project->milestones()->create(['name' => $name, 'description' => 'Submit a readable report and explain the design and tests.',
                'weight' => $weight, 'points' => $weight, 'due_at' => now()->addDays($days)->setTime(17, 0),
                'deliverable_types' => ['file', 'link'], 'position' => $position]);
        }
        if ($formation) {
            foreach (range(1, 3) as $number) {
                $project->teams()->create(['name' => 'Practice Team '.$number]);
            }

            return;
        }
        foreach (range(1, $scenario['teams']) as $number) {
            $members = $number === 1 ? [$this->people['student'], $this->mates[0]] : [$this->mates[1], $this->mates[2]];
            $team = $project->teams()->create(['name' => 'Testing Team '.$number, 'leader_id' => $members[0]->id, 'leader_assigned_by' => $professor->id]);
            $team->members()->attach(array_map(fn ($member) => $member->id, $members));
            $this->tasks($team, $professor);
            $this->submission($team, $project->milestones()->where('position', 0)->firstOrFail(), 'Graded');
            $this->submission($team, $project->milestones()->where('position', 1)->firstOrFail(), $number === 1 ? $scenario['state'] : 'Submitted');
            TaIssue::create(['project_id' => $project->id, 'team_id' => $team->id, 'reported_by' => $this->people['ta']->id,
                'title' => 'Demo: clarify ERD relationships', 'description' => 'The team needs clarification on optional relationships before final review.', 'priority' => 'medium', 'status' => 'open']);
        }
    }

    private function tasks(Team $team, User $creator): void
    {
        foreach ([['Write requirements', 'done', -3], ['Implement the main workflow', 'in_progress', -1],
            ['Review the ERD', 'in_review', 2], ['Prepare the demonstration', 'to_do', 4]] as [$title, $status, $days]) {
            if ($team->project->isFinished()) {
                $status = 'done';
                $days = -3;
            }
            $task = $team->tasks()->create(['title' => $title, 'description' => 'Fictional task for testing board actions, validation and status changes.',
                'assignee_id' => $team->leader_id, 'created_by' => $creator->id, 'official' => ! $team->project->isIndependent(),
                'status' => $status, 'priority' => $days < 0 ? 'high' : 'medium', 'due_at' => now()->addDays($days),
                'blocked' => $status === 'in_progress', 'blocked_reason' => $status === 'in_progress' ? 'Waiting for clarification on the API response.' : null,
                'completed_at' => $status === 'done' ? now()->subDays(2) : null]);
            $task->history()->create(['user_id' => $creator->id, 'to' => $status, 'note' => 'Fictional testing scenario']);
            $task->comments()->create(['user_id' => $team->leader_id, 'body' => 'Demo discussion: check the acceptance criteria before moving this task.']);
            if ($task->blocked) {
                Blocker::create(['team_id' => $team->id, 'task_id' => $task->id, 'reported_by' => $team->leader_id,
                    'category' => 'technical', 'description' => 'Waiting for an agreed response format before implementing the API client.', 'status' => 'open']);
            }
        }
        ProjectMessage::create(['project_id' => $team->project_id, 'team_id' => $team->id, 'user_id' => $team->leader_id,
            'body' => 'Demo team discussion: review the board and confirm who will test the next delivery.', 'broadcast' => false]);
    }

    private function submission(Team $team, Milestone $milestone, string $state): void
    {
        $graded = $state === 'Graded';
        $grade = $graded ? round($milestone->weight * 0.8, 1) : null;
        $submittedAt = $graded ? $milestone->due_at->copy()->subDay() : now()->subDays(2);
        $submission = Submission::create(['team_id' => $team->id, 'milestone_id' => $milestone->id, 'status' => $state,
            'grade' => $grade, 'finalized_at' => $graded ? $submittedAt->copy()->addHour() : null, 'revision' => $state === 'Needs resubmission' ? 2 : 1]);
        foreach (range(1, $state === 'Needs resubmission' ? 2 : 1) as $number) {
            $version = $submission->versions()->create(['submitter_id' => $team->leader_id, 'number' => $number,
                'note' => 'Fictional delivery for testing review and download workflows.', 'links' => []]);
            $version->forceFill(['created_at' => $submittedAt->copy()->addMinutes($number - 1)])->save();
            $content = "Milestone demo report\nProject: {$team->project->title}\nMilestone: {$milestone->name}\nVersion: {$number}\nThis is fictional test content.\n";
            Attachment::create(['submission_version_id' => $version->id, 'project_id' => $team->project_id, 'uploader_id' => $team->leader_id,
                'label' => 'Report', 'name' => 'demo-report-v'.$number.'.txt', 'mime' => 'text/plain', 'size' => strlen($content), 'sha256' => hash('sha256', $content), 'content' => $content]);
        }
        if ($graded || $state === 'Needs resubmission') {
            $scores = $graded ? $team->project->criteria()->pluck('id')->mapWithKeys(fn ($id) => [$id => 40])->all() : [];
            $submission->reviews()->create(['submission_version_id' => $version->id, 'reviewer_id' => $this->people['professor']->id,
                'action' => $graded ? 'finalize' : 'resubmit', 'grade' => $grade, 'scores' => $scores, 'adjustments' => [],
                'feedback' => $graded ? 'Clear work. Improve the explanation of your test cases.' : 'Add ERD cardinalities and tests for invalid input, then resubmit.']);
        }
    }

    private function independent(array $scenario): void
    {
        $owner = $this->people[$scenario['owner']];
        $project = Project::firstOrCreate(['title' => $scenario['title'], 'owner_id' => $owner->id], [
            'type' => 'independent', 'status' => $scenario['status'], 'description' => 'A fictional student-led project for testing teams, tasks and invitations.',
            'join_code' => Str::upper(Str::random(8)), 'completed_at' => $scenario['status'] === 'completed' ? now()->subDays(3) : null,
        ]);
        if (! $project->wasRecentlyCreated) {
            return;
        }
        $team = $project->teams()->create(['name' => 'Project team', 'leader_id' => $owner->id]);
        $team->members()->attach([$owner->id, $this->mates[3]->id]);
        $this->tasks($team, $owner);
        $invitee = $scenario['owner'] === 'student' ? $this->people['independent'] : $this->mates[1];
        if ($scenario['status'] === 'active') {
            ProjectInvitation::create(['project_id' => $project->id, 'invited_by' => $owner->id, 'invitee_id' => $invitee->id,
                'identifier' => $invitee->email, 'status' => 'pending', 'expires_at' => now()->addDays(7)]);
        }
    }

    private function sharedRecords(): void
    {
        foreach (['open', 'in_progress', 'resolved'] as $index => $status) {
            ProblemReport::firstOrCreate(['reference' => 'MS-DEMO-'.($index + 1)], ['name' => 'Demo Student',
                'email' => $this->people['student']->email, 'category' => 'other', 'status' => $status,
                'description' => 'Fictional report for testing the Admin status workflow: '.$status.'.']);
        }
        foreach ($this->people as $user) {
            if (! $user->notifications()->where('data->demo_testing', true)->exists()) {
                $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => AcademicUpdate::class,
                    'data' => ['message' => 'New fictional testing scenarios are available in your dashboard.',
                        'url' => DashboardRoute::url($user), 'category' => null, 'demo_testing' => true]]);
            }
        }
    }
}
