<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\Submission;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\DemoTestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoTestingSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_extra_demo_scenarios_cover_roles_without_enrolling_independent_students_in_academic_courses(): void
    {
        $this->seed(DemoTestingSeeder::class);
        $projects = Project::where('title', 'like', 'Demo:%')->pluck('id');
        $this->assertCount(7, $projects);
        $this->assertSame(2, Course::where('code', 'like', 'TEST %')->count());
        $this->assertSame(28, Task::whereHas('team', fn ($team) => $team->whereIn('project_id', $projects))->count());
        $this->assertSame(8, Submission::whereHas('team', fn ($team) => $team->whereIn('project_id', $projects))->count());
        $this->assertDatabaseHas('submissions', ['status' => 'Needs resubmission']);
        $this->assertDatabaseHas('submissions', ['status' => 'Submitted']);
        $independent = User::where('email', 'independent@demo.milestone.test')->firstOrFail();
        $this->assertSame(2, Project::whereIn('id', $projects)->where('owner_id', $independent->id)->count());
        $this->assertFalse(DB::table('course_user')->where('user_id', $independent->id)->where('role', 'student')->exists());
        $this->assertTrue(ProjectInvitation::where('invitee_id', $independent->id)->where('status', 'pending')->exists());
        $this->assertSame(4, User::where('email', 'like', 'testing.%@demo.milestone.test')->whereNotNull('email_verified_at')->count());
    }

    public function test_repeating_the_seeder_does_not_duplicate_records_or_overwrite_testing_changes(): void
    {
        $this->seed(DemoTestingSeeder::class);
        $project = Project::where('title', 'Demo: Student Budget Planner')->firstOrFail();
        $task = Task::whereHas('team', fn ($team) => $team->where('project_id', $project->id))->firstOrFail();
        $task->update(['title' => 'My edited testing task', 'status' => 'in_progress']);
        $project->update(['description' => 'My testing changes must survive another seed.']);
        $before = array_map(fn ($table) => DB::table($table)->count(), ['users', 'projects', 'tasks', 'submissions', 'notifications', 'project_invitations']);
        $password = User::where('email', 'admin@demo.milestone.test')->value('password');

        $this->seed(DemoTestingSeeder::class);

        $this->assertSame($before, array_map(fn ($table) => DB::table($table)->count(), ['users', 'projects', 'tasks', 'submissions', 'notifications', 'project_invitations']));
        $this->assertSame('My edited testing task', $task->fresh()->title);
        $this->assertSame('My testing changes must survive another seed.', $project->fresh()->description);
        $this->assertSame($password, User::where('email', 'admin@demo.milestone.test')->value('password'));
    }

    public function test_testing_scenarios_cannot_be_added_in_production(): void
    {
        $before = Project::count();
        $this->app['env'] = 'production';
        (new DemoTestingSeeder)->run();
        $this->assertSame($before, Project::count());
    }
}
