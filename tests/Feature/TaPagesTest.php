<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Submission;
use App\Models\TaIssue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The TA pages read real data for explicitly assigned projects only (FR-63, FR-77 to FR-83). */
class TaPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function sara(): User
    {
        return User::where('email', 'ta@demo.milestone.test')->firstOrFail();
    }

    private function capstone(): Project
    {
        return Project::where('title', 'Software Engineering Capstone')->firstOrFail();
    }

    public function test_the_dashboard_shows_assigned_projects_deadlines_and_blockers(): void
    {
        $this->actingAs($this->sara())->get(route('ta.dashboard'))
            ->assertOk()->assertSee('Software Engineering Capstone')->assertSee('Team 1')
            ->assertSee('Open blockers')->assertSee('can’t export the ERD', false);
    }

    public function test_a_ta_with_no_assignment_sees_an_empty_state(): void
    {
        $ta = User::factory()->create(['role' => 'TA', 'status' => 'active']);
        $this->actingAs($ta)->get(route('ta.dashboard'))->assertOk()->assertSee('No assigned projects yet')->assertDontSee('Software Engineering Capstone');
        $this->actingAs($ta)->get(route('ta.reviews'))->assertOk()->assertSee('Nothing to review');
    }

    public function test_the_assignments_page_lists_only_the_tas_own_projects_and_access(): void
    {
        $this->actingAs($this->sara())->get(route('ta.assignments'))->assertOk()
            ->assertSee('Software Engineering Capstone')->assertSee('Full review')->assertSee('Final grades remain professor-only.');

        $ta = User::factory()->create(['role' => 'TA', 'status' => 'active']);
        $this->actingAs($ta)->get(route('ta.assignments'))->assertOk()
            ->assertSee('No active assignments')->assertDontSee('Software Engineering Capstone');
    }

    public function test_the_review_queue_lists_submissions_and_opens_a_grade_free_review(): void
    {
        $waiting = Submission::whereHas('team', fn ($q) => $q->where('project_id', $this->capstone()->id))->where('status', 'Submitted')->firstOrFail();

        $this->actingAs($this->sara())->get(route('ta.reviews'))->assertOk()->assertSee($waiting->team->name);
        $this->actingAs($this->sara())->get(route('ta.submissions.show', $waiting->id))
            ->assertOk()->assertSee('TA review')->assertDontSee('name="grade"', false)->assertDontSee('Release and finalize');

        // FR-78: a TA without the assignment can't open it.
        $other = User::factory()->create(['role' => 'TA', 'status' => 'active']);
        $this->actingAs($other)->get(route('ta.submissions.show', $waiting->id))->assertForbidden();
    }

    public function test_a_ta_reports_an_issue_and_the_professor_updates_its_status(): void
    {
        $project = $this->capstone();
        $this->actingAs($this->sara())->post(route('ta.issues.store'), [
            'project_id' => $project->id, 'title' => 'Team 3 missed two meetings', 'description' => 'Nobody from Team 3 came to the last two check-ins.', 'priority' => 'high',
        ])->assertRedirect(route('ta.issues'));
        $issue = TaIssue::where('title', 'Team 3 missed two meetings')->firstOrFail();

        $this->actingAs(User::where('email', 'professor@demo.milestone.test')->first())->get(route('professor.teams.index', ['project' => $project->id]))->assertSee('Team 3 missed two meetings');
        $this->post(route('professor.ta-issues.update', $issue->id), ['status' => 'in_progress'])->assertRedirect();
        $this->assertSame('in_progress', $issue->fresh()->status);
        $this->actingAs($this->sara())->get(route('ta.issues'))->assertSee('In progress');

        // A TA can't report on a project they're not assigned to.
        $other = User::factory()->create(['role' => 'TA', 'status' => 'active']);
        $this->actingAs($other)->post(route('ta.issues.store'), ['project_id' => $project->id, 'title' => 'x', 'description' => 'xxxxxxxxxxxx', 'priority' => 'low'])->assertForbidden();
    }

    public function test_the_tasks_page_lists_open_tasks_with_review_first(): void
    {
        $this->actingAs($this->sara())->get(route('ta.tasks'))->assertOk()->assertSeeInOrder(['API contract', 'Research summary']);
    }
}
