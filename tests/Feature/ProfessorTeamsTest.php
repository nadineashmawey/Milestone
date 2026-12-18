<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Professor Teams on the database (FR-39, FR-41 to FR-45). */
class ProfessorTeamsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function lee(): User
    {
        return User::where('email', 'professor@demo.milestone.test')->firstOrFail();
    }

    private function student(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    private function capstone(): Project
    {
        return Project::where('title', 'Software Engineering Capstone')->firstOrFail();
    }

    private function team(string $name): Team
    {
        return $this->capstone()->teams()->where('name', $name)->firstOrFail();
    }

    public function test_the_page_shows_the_real_teams_and_only_opens_for_the_professor(): void
    {
        $this->actingAs($this->lee())->get(route('professor.teams.index', ['project' => $this->capstone()->id]))
            ->assertOk()->assertSee('Team 1')->assertSee('Malek Mansour')->assertSee('Hany Wael')->assertDontSee('Youssef');
        $this->actingAs(User::where('email', 'student@demo.milestone.test')->first())->get(route('professor.teams.index'))->assertForbidden();
    }

    public function test_saved_drafts_appear_in_the_team_project_selector(): void
    {
        $draft = Project::create([
            'professor_id' => $this->lee()->id, 'course_id' => $this->capstone()->course_id,
            'type' => 'academic', 'title' => 'New draft project', 'status' => 'draft',
        ]);

        $this->actingAs($this->lee())->get(route('professor.teams.index', ['project' => $draft->id]))
            ->assertOk()->assertSee('New draft project (Draft)')->assertSee('Publish this project to manage teams');
    }

    public function test_professor_can_create_a_team_and_assign_an_unassigned_student(): void
    {
        $project = Project::create([
            'professor_id' => $this->lee()->id, 'course_id' => $this->capstone()->course_id,
            'type' => 'academic', 'title' => 'New team project', 'status' => 'active',
        ]);
        $student = $this->student('Malek Mansour');
        $project->participants()->attach($student, ['permission' => 'student']);

        $this->actingAs($this->lee())->post(route('professor.teams.create', $project), ['name' => 'Team Alpha'])
            ->assertRedirect(route('professor.teams.index', ['project' => $project->id]));
        $team = $project->teams()->where('name', 'Team Alpha')->firstOrFail();
        $this->post(route('professor.teams.members.add', $project), ['student_id' => $student->id, 'team_id' => $team->id])
            ->assertSessionHasNoErrors();
        $this->assertTrue($team->members()->where('users.id', $student->id)->exists());
        $this->get(route('professor.teams.index', ['project' => $project->id]))
            ->assertOk()->assertSee('No other teams are available.');
    }

    public function test_random_placement_creates_teams_when_none_exist(): void
    {
        $project = Project::create([
            'professor_id' => $this->lee()->id, 'course_id' => $this->capstone()->course_id,
            'type' => 'academic', 'title' => 'Random teams project', 'status' => 'active', 'team_max' => 2,
        ]);
        $student = $this->student('Malek Mansour');
        $project->participants()->attach([$student->id, $this->student('Nour Saleh')->id], ['permission' => 'student']);
        $this->actingAs($this->lee())->post(route('professor.teams.auto-place', $project))->assertSessionHasNoErrors();
        $this->assertTrue($project->teams()->whereHas('members', fn ($q) => $q->where('users.id', $student->id))->exists());
    }

    public function test_random_placement_never_makes_a_team_below_the_minimum(): void
    {
        $project = Project::create([
            'professor_id' => $this->lee()->id, 'course_id' => $this->capstone()->course_id,
            'type' => 'academic', 'title' => 'Minimum project', 'status' => 'active', 'team_min' => 3, 'team_max' => 4,
        ]);
        $project->teams()->createMany([['name' => 'Team 1'], ['name' => 'Team 2'], ['name' => 'Team 3']]);
        $students = User::where('role', 'Student')->limit(8)->get();
        $sizes = fn () => $project->teams()->withCount('members')->pluck('members_count')->filter()->sort()->values()->all();

        // Five students make one team of four. One still needs a team, and empty teams stay empty.
        $project->participants()->attach($students->take(5)->modelKeys(), ['permission' => 'student']);
        $this->actingAs($this->lee())->post(route('professor.teams.auto-place', $project))->assertSessionHas('status', fn ($text) => str_contains($text, '4 students placed. 1 still needs a team'));
        $this->assertSame([4], $sizes());

        // Three more arrive: now there are enough for a second team.
        $project->participants()->attach($students->skip(5)->modelKeys(), ['permission' => 'student']);
        $this->post(route('professor.teams.auto-place', $project))->assertSessionHasNoErrors();
        $this->assertSame([4, 4], $sizes());
        $this->assertSame(3, $project->teams()->count());
    }

    public function test_removing_a_student_redistributes_open_tasks_and_keeps_finished_work(): void
    {
        $team = $this->team('Team 1');
        $nour = $this->student('Nour Saleh');
        $open = $team->tasks()->where('assignee_id', $nour->id)->where('status', '!=', 'done')->pluck('id');
        $done = $team->tasks()->where('assignee_id', $nour->id)->where('status', 'done')->pluck('id');
        $this->assertNotEmpty($open);
        $this->assertNotEmpty($done);

        $this->actingAs($this->lee())->post(route('professor.teams.members.remove', [$team->id, $nour->id]))->assertSessionHasErrors('confirm');
        $this->actingAs($this->lee())->post(route('professor.teams.members.remove', [$team->id, $nour->id]), ['confirm' => '1'])->assertRedirect();

        $this->assertFalse($team->members()->where('users.id', $nour->id)->exists());
        foreach ($open as $id) {
            $this->assertNotSame($nour->id, Task::find($id)->assignee_id);
            $this->assertNotNull(Task::find($id)->assignee_id);
        }
        foreach ($done as $id) {
            $this->assertSame($nour->id, Task::find($id)->assignee_id);
        }
        $this->assertTrue(AuditLog::where('action', 'team.member_removed')->exists());
    }

    public function test_moving_below_the_minimum_warns_but_does_not_block(): void
    {
        $team4 = $this->team('Team 4');
        $hany = $this->student('Hany Wael');
        $team1 = $this->team('Team 1');
        $this->capstone()->update(['team_max' => 5]);

        $this->actingAs($this->lee())->post(route('professor.teams.members.move', [$team1->id, $this->student('Malek Mansour')->id]), ['team_id' => $team4->id, 'confirm' => '1'])
            ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'Moved Malek Mansour'));
        $this->assertTrue($team4->members()->where('users.id', $this->student('Malek Mansour')->id)->exists());

        $this->actingAs($this->lee())->post(route('professor.teams.members.move', [$team4->id, $hany->id]), ['team_id' => $team1->id, 'confirm' => '1'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Warning: Team 4 now has 1 student'));
    }

    public function test_leader_swap_merge_and_split(): void
    {
        $team1 = $this->team('Team 1');
        $team2 = $this->team('Team 2');
        $malek = $this->student('Malek Mansour');

        // FR-39
        $this->actingAs($this->lee())->post(route('professor.teams.leader', $team1->id), ['leader' => $malek->id])->assertRedirect();
        $this->assertSame($malek->id, $team1->fresh()->leader_id);

        // FR-45 swap
        $laila = $this->student('Laila Fawzy');
        $this->actingAs($this->lee())->post(route('professor.teams.swap', $this->capstone()->id), ['first' => $malek->id, 'second' => $laila->id, 'confirm' => '1'])->assertRedirect();
        $this->assertTrue($team2->members()->where('users.id', $malek->id)->exists());
        $this->assertTrue($team1->members()->where('users.id', $laila->id)->exists());

        // FR-45 split, then merge back.
        $this->actingAs($this->lee())->post(route('professor.teams.split', $team2->id), ['students' => [$malek->id], 'confirm' => '1'])->assertRedirect();
        $new = $this->capstone()->teams()->whereHas('members', fn ($q) => $q->where('users.id', $malek->id))->firstOrFail();
        $this->assertNotSame($team2->id, $new->id);
        $this->assertSame($malek->id, $new->leader_id);

        $this->actingAs($this->lee())->post(route('professor.teams.merge', $this->team('Team 4')->id), ['from' => $new->id, 'confirm' => '1'])->assertRedirect();
        $this->assertNull(Team::find($new->id));
        $this->assertTrue($this->team('Team 4')->members()->where('users.id', $malek->id)->exists());

        // A team that already submitted milestone work can't be merged away.
        $this->actingAs($this->lee())->post(route('professor.teams.merge', $this->team('Team 4')->id), ['from' => $team1->id, 'confirm' => '1'])->assertSessionHasErrors('from');
    }

    public function test_leave_requests_are_approved_or_rejected(): void
    {
        $team = $this->team('Team 2');
        $ziad = $this->student('Ziad Amr');
        $leave = LeaveRequest::create(['team_id' => $team->id, 'user_id' => $ziad->id, 'reason' => 'My schedule changed.']);

        $this->actingAs($this->lee())->post(route('professor.teams.leave-request', $leave->id), ['decision' => 'reject'])->assertRedirect();
        $this->assertSame('rejected', $leave->fresh()->status);
        $this->assertTrue($team->members()->where('users.id', $ziad->id)->exists());

        $again = LeaveRequest::create(['team_id' => $team->id, 'user_id' => $ziad->id, 'reason' => 'Still changed.']);
        $this->actingAs($this->lee())->post(route('professor.teams.leave-request', $again->id), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('approved', $again->fresh()->status);
        $this->assertFalse($team->members()->where('users.id', $ziad->id)->exists());
        $this->actingAs($this->lee())->get(route('professor.teams.index'))->assertSee('Ziad Amr');
    }

    public function test_another_professor_cant_change_these_teams(): void
    {
        $other = User::factory()->create(['role' => 'Professor', 'status' => 'active']);
        $team = $this->team('Team 1');
        $this->actingAs($other)->post(route('professor.teams.leader', $team->id), ['leader' => $this->student('Malek Mansour')->id])->assertForbidden();
    }
}
