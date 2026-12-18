<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_search_requires_a_signed_in_user_and_a_meaningful_query(): void
    {
        $this->getJson(route('global-search', ['q' => 'capstone']))->assertUnauthorized();

        $student = User::where('email', 'student@demo.milestone.test')->firstOrFail();
        $this->actingAs($student)->getJson(route('global-search', ['q' => 'c']))
            ->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_student_search_returns_only_projects_tasks_and_people_they_can_access(): void
    {
        $student = User::where('email', 'student@demo.milestone.test')->firstOrFail();
        $outsider = User::factory()->create(['role' => 'professor']);
        Project::create(['professor_id' => $outsider->id, 'title' => 'Private Quantum Project', 'status' => 'active']);

        $this->actingAs($student)->getJson(route('global-search', ['q' => 'Software']))
            ->assertOk()->assertJsonFragment(['title' => 'Software Engineering Capstone']);

        $this->getJson(route('global-search', ['q' => 'Quantum']))
            ->assertOk()->assertJsonMissing(['title' => 'Private Quantum Project']);

        $this->getJson(route('global-search', ['q' => 'Research']))
            ->assertOk()->assertJsonFragment(['title' => 'Research summary', 'type' => 'Task']);
    }

    public function test_search_never_shows_tasks_the_person_cannot_open(): void
    {
        $student = User::where('email', 'student@demo.milestone.test')->firstOrFail();
        $professor = User::where('email', 'professor@demo.milestone.test')->firstOrFail();
        $project = Project::where('title', 'Software Engineering Capstone')->firstOrFail();
        $other = $project->teams()->whereHas('members')->whereDoesntHave('members', fn ($member) => $member->where('users.id', $student->id))->firstOrFail();
        $task = Task::create(['team_id' => $other->id, 'title' => 'Zebra plan', 'created_by' => $professor->id, 'due_at' => now()->addDay(), 'priority' => 'low', 'status' => 'to_do']);
        $other->members()->first()->forceFill(['student_id' => '2299887'])->save();
        $search = fn (User $user, string $text) => $this->actingAs($user)->getJson(route('global-search', ['q' => $text]))->assertOk();

        $search($student, 'Zebra')->assertJsonCount(0, 'items');
        $search($student, '2299887')->assertJsonCount(0, 'items');
        $search(User::where('email', 'admin@demo.milestone.test')->firstOrFail(), 'Zebra')->assertJsonCount(0, 'items');
        $search($professor, 'Zebra')->assertJsonFragment(['title' => 'Zebra plan', 'url' => route('work.tasks.show', $task)]);
    }

    public function test_admin_can_search_people_and_the_navbar_exposes_search_and_project_switching(): void
    {
        $admin = User::where('email', 'admin@demo.milestone.test')->firstOrFail();
        $this->actingAs($admin)->getJson(route('global-search', ['q' => 'Aya']))
            ->assertOk()->assertJsonFragment(['title' => 'Aya Hassan', 'type' => 'Person']);

        $student = User::where('email', 'student@demo.milestone.test')->firstOrFail();
        $this->actingAs($student)->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('data-global-search-open', false)
            ->assertSee('data-global-search-input', false)
            ->assertSee('data-project-switch', false);
    }
}
