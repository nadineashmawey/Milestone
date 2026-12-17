<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function asAya(): static
    {
        return $this->actingAs(User::where('email', 'student@demo.milestone.test')->firstOrFail());
    }

    public function test_it_greets_the_student_with_the_date_and_a_summary(): void
    {
        $this->asAya()->get('/student/dashboard')
            ->assertOk()
            ->assertSee('Tuesday, October 13')
            ->assertSee('Good morning, Aya')
            ->assertSee('4 tasks to focus on, 1 deadline this week.');
    }

    public function test_it_lists_what_needs_the_students_action(): void
    {
        $this->asAya()->get('/student/dashboard')
            ->assertOk()
            ->assertSee('Needs your action')
            ->assertSee('M2 Design Document needs a resubmission')
            ->assertSee('Resubmit M2')
            ->assertSee('Research summary is overdue')
            ->assertSee('Karim Saleh asked to join Campus Navigation App');
    }

    public function test_every_project_shows_its_type_and_the_tasks_show_their_flags(): void
    {
        $this->asAya()->get('/student/dashboard')->assertOk()
            ->assertSeeInOrder(['Software Engineering Capstone', 'Academic'], false)
            ->assertSee('Campus Navigation App')
            ->assertSee('Independent')
            ->assertSee('Overdue')
            ->assertSee('Blocked')
            ->assertSee('Student Budget Planner')
            ->assertSee('No grade')
            ->assertSee('47 / 50');
    }

    public function test_progress_comes_from_finished_work(): void
    {
        // Capstone: only M1 (weight 20) is graded. Campus: 2 of 7 tasks are done.
        $this->asAya()->get('/student/dashboard')->assertSee('20%')->assertSee('29%');

        Task::where('title', 'Wireframes')->update(['status' => 'done']);
        $this->get('/student/dashboard')->assertSee('43%');
    }

    public function test_deadlines_are_listed_nearest_first_with_a_countdown(): void
    {
        $this->asAya()->get('/student/dashboard')
            ->assertSeeInOrder(['M2 · Design Document', 'M3 · Final Demo'])
            ->assertSee('5 days left');
    }

    public function test_a_team_member_sees_their_own_tasks_and_no_leader_items(): void
    {
        $this->actingAs(User::where('email', 'malek.mansour@university.edu')->firstOrFail())
            ->get('/student/dashboard')
            ->assertOk()
            ->assertSee('Good morning, Malek')
            ->assertSee('API contract')
            ->assertSee('Indoor map data')
            ->assertSee('See the feedback')
            ->assertDontSee('Research summary')
            ->assertDontSee('Karim Saleh asked to join');
    }

    public function test_a_student_only_sees_their_own_projects(): void
    {
        $this->actingAs(User::where('email', 'laila.fawzy@university.edu')->firstOrFail())
            ->get('/student/dashboard')
            ->assertOk()
            ->assertSee('Software Engineering Capstone')
            ->assertDontSee('Campus Navigation App')
            ->assertDontSee('Research summary');
    }

    public function test_the_empty_state_offers_ways_to_join_or_create_a_project(): void
    {
        $this->actingAs(User::where('email', 'independent@demo.milestone.test')->firstOrFail())
            ->get('/student/dashboard?state=empty')
            ->assertOk()
            ->assertSee('You’re not in any projects yet.')
            ->assertSee('Join with a code')
            ->assertSee('Create an independent project')
            ->assertDontSee('Needs your action');
    }

    public function test_the_loading_state_shows_a_skeleton(): void
    {
        $this->asAya()->get('/student/dashboard?state=loading')
            ->assertOk()
            ->assertSee('Loading your dashboard')
            ->assertSee('as-skeleton', false)
            ->assertDontSee('My upcoming tasks');
    }

    public function test_the_error_state_shows_a_plain_message_and_retry(): void
    {
        $this->asAya()->get('/student/dashboard?state=error')
            ->assertOk()
            ->assertSee('We couldn’t load your dashboard.')
            ->assertSee('Try again')
            ->assertSee('role="alert"', false);
    }

    public function test_unknown_states_fall_back_to_the_populated_page(): void
    {
        $this->asAya()->get('/student/dashboard?state=bogus')->assertOk()->assertSee('My upcoming tasks');
    }

    public function test_with_nobody_signed_in_the_demo_student_stands_in(): void
    {
        $this->get('/student/dashboard')->assertOk()->assertSee('Good morning, Aya');
    }

    public function test_archived_projects_move_to_completed(): void
    {
        Project::where('title', 'Campus Navigation App')->update(['status' => 'archived']);

        $this->asAya()->get('/student/dashboard')
            ->assertSeeInOrder(['Completed', 'Campus Navigation App'])
            ->assertDontSee('Karim Saleh asked to join');
    }

    public function test_the_next_step_is_the_first_thing_waiting_on_the_student(): void
    {
        $this->actingAs(\App\Models\User::where('email', 'student@demo.milestone.test')->first())->get('/student/dashboard')
            ->assertSeeInOrder(['Your next step', 'M2 Design Document needs a resubmission', 'Good morning, Aya']);
    }

    public function test_the_tour_opens_on_the_first_visit_only(): void
    {
        $student = \App\Models\User::where('email', 'student@demo.milestone.test')->first();

        $this->actingAs($student)->get('/student/dashboard')->assertSee('data-as-tour', false)->assertSee('Welcome to Milestone, Aya');
        $this->post('/student/dashboard/tour')->assertRedirect('/student/dashboard');
        $this->get('/student/dashboard')->assertDontSee('data-as-tour', false);
        $this->get('/student/dashboard?tour=1')->assertSee('data-as-tour', false);
    }

    public function test_deadlines_download_as_a_calendar_file(): void
    {
        $response = $this->actingAs(\App\Models\User::where('email', 'student@demo.milestone.test')->first())->get('/student/deadlines.ics')
            ->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->assertDownload('milestone-deadlines.ics');

        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $response->getContent());
        $this->assertStringContainsString('SUMMARY:M2 · Design Document due', $response->getContent());
        $this->assertStringContainsString('DTSTART:'.\Carbon\CarbonImmutable::parse('2026-10-18 17:00')->utc()->format('Ymd\THis\Z'), $response->getContent());
        $this->assertStringNotContainsString('M1 ·', $response->getContent());
    }
}
