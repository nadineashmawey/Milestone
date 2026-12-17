<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Support\ZinaDemoData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfessorDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function asProfessor(): static
    {
        return $this->actingAs(User::where('email', 'professor@demo.milestone.test')->first());
    }

    public function test_the_figures_projects_and_deadlines_come_from_the_database(): void
    {
        $capstone = Project::where('title', 'Software Engineering Capstone')->first();
        $capstone->teams()->create(['name' => 'Team 9']);
        Project::where('title', 'Web Development Workshop')->update(['status' => 'archived']);

        $this->asProfessor()->get('/professor/dashboard')
            ->assertSeeInOrder(['Active projects', '2', 'Across 2 courses', 'Teams', '15'])
            ->assertSee('2 supervised projects across 15 teams.')
            ->assertSee('CS 490 · 9 teams')
            ->assertDontSee('CS 210 · 5 teams');
        $this->assertSame(15, Team::whereIn('project_id', Project::where('status', 'active')->where('professor_id', User::where('email', 'professor@demo.milestone.test')->value('id'))->pluck('id'))->count());
    }

    public function test_a_professor_with_no_projects_gets_the_empty_state(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'Professor', 'name' => 'Dr. New']))
            ->get('/professor/dashboard')
            ->assertOk()
            ->assertSee('Good morning, Dr. New')
            ->assertSee('Create your first project.');
    }
    public function test_it_greets_the_professor_and_offers_create_project(): void
    {
        $this->asProfessor()->get('/professor/dashboard')
            ->assertOk()
            ->assertSee('Good morning, Professor Lee')
            ->assertSee('Tuesday, October 13')
            ->assertSee('Create project');
    }

    public function test_it_shows_the_four_summary_figures(): void
    {
        $this->asProfessor()->get('/professor/dashboard')
            ->assertSeeInOrder(['Active projects', '3', 'Teams', '19', '2 students unassigned', 'Waiting for review', '2', 'At-risk teams', '0']);
    }

    public function test_needs_attention_is_prioritised_and_names_the_page_owner_until_it_exists(): void
    {
        $response = $this->asProfessor()->get('/professor/dashboard')
            ->assertSeeInOrder(['Due soon', 'Waiting on you', 'Watch'])
            ->assertSeeInOrder(['Team 3 submitted M2 Design Document', 'Team 2 submitted M2 Design Document'])
            ->assertSee('Dina Nasser and Karim Saleh are unassigned')
            ->assertSee('Team 4 has 1 member, below the minimum of 2');

        // Each item links to its owner's page once that route exists, and says whose page it is until then.
        foreach (['professor.teams.index' => 'Professor Teams is Jana’s page'] as $route => $note) {
            \Illuminate\Support\Facades\Route::has($route)
                ? $response->assertSee('href="'.route($route).'"', false)->assertDontSee($note)
                : $response->assertSee($note.', coming soon');
        }
    }

    public function test_project_cards_do_not_invent_a_risk_level_and_show_the_type(): void
    {
        $this->asProfessor()->get('/professor/dashboard')
            ->assertSee('Risk: not enough data')
            ->assertDontSee('Simulated')
            ->assertSee('Academic')
            ->assertSee('Overall progress');
    }

    public function test_deadlines_and_activity_are_shown_separately_from_notifications(): void
    {
        $this->asProfessor()->get('/professor/dashboard')
            ->assertSee('Upcoming deadlines')
            ->assertSeeInOrder(['Database Systems', 'Software Engineering Capstone', 'Web Development Workshop'])
            ->assertSee('Recent activity')
            ->assertSeeInOrder(['Malek Mansour', 'moved “API contract” to In Review', 'Sara Ahmed', 'Salma Nabil'])
            ->assertSee('Team 1 · Software Engineering Capstone · 12 minutes ago')
            ->assertSee('Alerts meant for you are in');
    }

    public function test_activity_and_attention_only_cover_the_professors_own_projects(): void
    {
        $other = User::factory()->create(['role' => 'Professor', 'name' => 'Dr. Other']);
        Project::create(['professor_id' => $other->id, 'title' => 'Robotics Lab', 'status' => 'active', 'published_at' => now()])
            ->teams()->create(['name' => 'Team 1']);

        $this->actingAs($other)->get('/professor/dashboard')
            ->assertOk()
            ->assertSee('Robotics Lab')
            ->assertDontSee('Malek Mansour')
            ->assertDontSee('Team 2 submitted');
    }

    public function test_a_leave_request_reaches_the_professor(): void
    {
        $team = Project::where('title', 'Software Engineering Capstone')->first()->teams()->where('name', 'Team 1')->first();
        \App\Models\LeaveRequest::create(['team_id' => $team->id, 'user_id' => User::where('email', 'student@demo.milestone.test')->value('id'), 'reason' => 'My schedule no longer overlaps with the team.']);

        $this->asProfessor()->get('/professor/dashboard')
            ->assertSee('Aya Hassan asked to leave Team 1')
            ->assertSee('My schedule no longer overlaps');
    }

    public function test_each_state_renders(): void
    {
        $this->asProfessor()->get('/professor/dashboard?state=empty')->assertOk()->assertSee('Create your first project.')->assertDontSee('Needs attention');
        $this->asProfessor()->get('/professor/dashboard?state=loading')->assertOk()->assertSee('Loading your dashboard');
        $this->asProfessor()->get('/professor/dashboard?state=error')->assertOk()->assertSee('We couldn’t load your dashboard.')->assertSee('Try again');
    }

    public function test_the_professor_navigation_is_shown(): void
    {
        // The navbar follows the one current role (here the demo role), not the page.
        $this->withSession([ZinaDemoData::SESSION_KEY => ['context' => ['role' => 'professor']]])
            ->get('/professor/dashboard')
            ->assertSee('Professor navigation')
            ->assertSee('Risk Radar')
            ->assertSee('aria-current="page"', false);
    }

    public function test_the_next_step_opens_the_submission_that_closes_soonest(): void
    {
        $submission = \App\Models\Submission::whereHas('team', fn ($team) => $team->where('name', 'Team 3'))->where('status', 'Submitted')->sole();

        $this->asProfessor()->get('/professor/dashboard')
            ->assertSee(', 2 waiting')
            ->assertSeeInOrder(['Your next step', 'Review Team 3’s M2 submission', '2 submissions waiting', 'Good morning'])
            ->assertSee('href="'.route('professor.submissions.show', $submission).'"', false);
        $this->get(route('professor.submissions.show', $submission))->assertOk();
    }

    public function test_risk_estimates_and_extensions_from_the_other_pages_show_here(): void
    {
        $project = Project::where('title', 'Software Engineering Capstone')->first();
        $team = $project->teams()->where('name', 'Team 2')->first();
        $milestone = $project->milestones[1];
        \App\Models\RiskEstimate::create(['team_id' => $team->id, 'milestone_id' => $milestone->id, 'state' => 'available', 'level' => 'high', 'probability' => .81, 'model_version' => 'test',
            'signals' => ['overdue_tasks' => 3], 'factors' => [['feature' => 'overdue_tasks', 'value' => 3, 'log_odds_contribution' => 1.4]]]);
        \App\Models\TeamDeadline::create(['team_id' => $team->id, 'milestone_id' => $milestone->id, 'due_at' => '2026-10-21 17:00:00']);

        $this->asProfessor()->get('/professor/dashboard')
            ->assertSeeInOrder(['At-risk teams', '1', 'Needs attention'])
            ->assertSee('Team 2 is at high risk of missing Design Document')
            ->assertSee('High risk')
            ->assertSee('Team 2 is the most at risk: 3 overdue tasks')
            ->assertSee('Team 2 extended to Oct 21')
            ->assertSee('M2 closes Oct 21');
    }
}
