<?php

namespace Tests\Feature;

use App\Models\Blocker;
use App\Models\Project;
use App\Models\ProjectMessage;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Services\TaskBoard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * The team board, tasks, blockers and project chat (SRS 6.5, FR-34, FR-49 to FR-58, FR-74, FR-80).
 */
class TaskBoardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function person(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function aya(): User
    {
        return $this->person('student@demo.milestone.test');
    }

    private function lee(): User
    {
        return $this->person('professor@demo.milestone.test');
    }

    private function sara(): User
    {
        return $this->person('ta@demo.milestone.test');
    }

    private function team1(): Team
    {
        return Project::where('title', 'Software Engineering Capstone')->firstOrFail()->teams()->where('name', 'Team 1')->firstOrFail();
    }

    private function campusTeam(): Team
    {
        return Project::where('title', 'Campus Navigation App')->firstOrFail()->teams()->firstOrFail();
    }

    private function teammate(Team $team, User $not): User
    {
        return $team->members()->where('users.id', '!=', $not->id)->firstOrFail();
    }

    public function test_the_board_shows_four_columns_and_flags_from_the_database(): void
    {
        $team = $this->team1();
        $this->actingAs($this->aya())->get(route('work.board', $team->project_id))
            ->assertOk()
            ->assertSeeInOrder(['To do', 'In progress', 'In review', 'Done'])
            ->assertSee('Research summary')
            ->assertSee('Overdue')
            ->assertSee('Blocked')
            ->assertSee('Official')
            ->assertSee('Proofread the design document');
    }

    public function test_only_staff_create_official_tasks_and_the_leader_adds_sub_tasks(): void
    {
        $team = $this->team1();
        $member = $this->teammate($team, $this->aya());

        // FR-49: the professor creates an official task.
        $this->actingAs($this->lee())->post(route('work.tasks.store', [$team->project_id, $team->id]), [
            'title' => 'Write the test plan', 'assignee_id' => $member->id, 'priority' => 'high', 'due_at' => '2026-10-25 17:00',
        ])->assertRedirect();
        $official = Task::where('title', 'Write the test plan')->firstOrFail();
        $this->assertTrue($official->official);
        $this->assertSame($member->id, $official->assignee_id);

        // A member can't create one; the leader can't create a top-level task either.
        $this->actingAs($member)->post(route('work.tasks.store', [$team->project_id, $team->id]), ['title' => 'Something', 'due_at' => '2026-10-22 17:00'])->assertForbidden();
        $this->actingAs($this->aya())->post(route('work.tasks.store', [$team->project_id, $team->id]), ['title' => 'Top level', 'due_at' => '2026-10-22 17:00'])->assertForbidden();

        // FR-50: the leader adds a sub-task under it.
        $this->actingAs($this->aya())->post(route('work.tasks.store', [$team->project_id, $team->id]), [
            'title' => 'Unit test checklist', 'parent_id' => $official->id, 'assignee_id' => $member->id, 'due_at' => '2026-10-22 17:00',
        ])->assertRedirect();
        $sub = Task::where('title', 'Unit test checklist')->firstOrFail();
        $this->assertSame($official->id, $sub->parent_id);
        $this->assertFalse($sub->official);

        // FR-52: title length.
        $this->actingAs($this->lee())->post(route('work.tasks.store', [$team->project_id, $team->id]), ['title' => 'ab', 'due_at' => '2026-10-22 17:00'])->assertSessionHasErrors('title');
    }

    public function test_students_move_their_work_but_only_a_reviewer_marks_an_official_task_done(): void
    {
        $team = $this->team1();
        $task = $team->tasks()->where('title', 'Upload design document')->firstOrFail();
        $aya = $this->aya();

        $this->actingAs($aya)->post(route('work.tasks.status', $task->id), ['status' => 'in_progress'])->assertRedirect();
        $this->actingAs($aya)->post(route('work.tasks.status', $task->id), ['status' => 'in_review'])->assertRedirect();
        $this->actingAs($aya)->post(route('work.tasks.status', $task->id), ['status' => 'done'])->assertSessionHasErrors('status');
        $this->assertSame('in_review', $task->fresh()->status);

        // FR-55: every change is recorded with who and when.
        $this->assertSame(['to_do', 'in_progress', 'in_review'], $task->history()->orderBy('id')->pluck('to')->all());
        $this->assertSame($aya->id, $task->history()->latest('id')->value('user_id'));

        // A full-review TA asks for changes, which flags the card; then the professor marks it done.
        $this->actingAs($this->sara())->post(route('work.tasks.status', $task->id), ['status' => 'changes', 'note' => 'Add the deployment view.'])->assertRedirect();
        $this->assertTrue($task->fresh()->changes_requested);
        $this->assertSame('in_progress', $task->fresh()->status);
        $this->actingAs($aya)->post(route('work.tasks.status', $task->id), ['status' => 'in_review']);
        $this->assertFalse($task->fresh()->changes_requested);
        $this->actingAs($this->lee())->post(route('work.tasks.status', $task->id), ['status' => 'done'])->assertRedirect();
        $this->assertSame('done', $task->fresh()->status);
        $this->assertNotNull($task->fresh()->completed_at);
    }

    public function test_independent_members_create_their_own_tasks_and_the_leader_reviews(): void
    {
        $team = $this->campusTeam();
        $aya = $this->aya();
        $member = $this->teammate($team, $aya);
        $other = $team->members()->whereNotIn('users.id', [$aya->id, $member->id])->firstOrFail();

        // FR-51: a member's task is always theirs.
        $this->actingAs($member)->post(route('work.tasks.store', [$team->project_id, $team->id]), ['title' => 'Fix the legend', 'assignee_id' => $other->id, 'due_at' => '2026-10-22 17:00'])->assertRedirect();
        $task = Task::where('title', 'Fix the legend')->firstOrFail();
        $this->assertSame($member->id, $task->assignee_id);

        // The leader assigns anyone.
        $this->actingAs($aya)->post(route('work.tasks.store', [$team->project_id, $team->id]), ['title' => 'Write release notes', 'assignee_id' => $other->id, 'due_at' => '2026-10-22 17:00'])->assertRedirect();
        $this->assertSame($other->id, Task::where('title', 'Write release notes')->value('assignee_id'));

        $this->actingAs($member)->post(route('work.tasks.status', $task->id), ['status' => 'in_progress']);
        $this->actingAs($member)->post(route('work.tasks.status', $task->id), ['status' => 'in_review']);
        $this->actingAs($member)->post(route('work.tasks.status', $task->id), ['status' => 'done'])->assertSessionHasErrors('status');
        $this->actingAs($aya)->post(route('work.tasks.status', $task->id), ['status' => 'done'])->assertRedirect();
        $this->assertSame('done', $task->fresh()->status);
    }

    public function test_people_outside_the_team_cant_see_or_change_it(): void
    {
        $team = $this->team1();
        $task = $team->tasks()->firstOrFail();
        $outsider = User::factory()->create(['role' => 'Student', 'status' => 'active', 'project_type' => 'miu']);

        $this->actingAs($outsider)->get(route('work.tasks.show', $task->id))->assertForbidden();
        $this->actingAs($outsider)->post(route('work.tasks.status', $task->id), ['status' => 'in_progress'])->assertForbidden();
        $this->actingAs($outsider)->get(route('work.board', $team->project_id))->assertForbidden();
        $this->actingAs($outsider)->post(route('work.messages.store', [$team->project_id, $team->id]), ['body' => 'hi'])->assertForbidden();
    }

    public function test_comments_notify_mentioned_teammates(): void
    {
        Notification::fake();
        $team = $this->team1();
        $task = $team->tasks()->firstOrFail();
        $member = $this->teammate($team, $this->aya());
        $first = strtok($member->name, ' ');

        $this->actingAs($this->aya())->post(route('work.tasks.comments', $task->id), ['body' => '@'.$first.' can you take a look?'])->assertRedirect();
        $this->assertDatabaseHas('task_comments', ['task_id' => $task->id, 'body' => '@'.$first.' can you take a look?']);
        Notification::assertSentTo($member, \App\Notifications\AcademicUpdate::class, fn ($n) => str_contains($n->message, 'mentioned you'));
        $this->actingAs($this->aya())->get(route('work.tasks.show', $task->id))->assertSee('can you take a look?');
    }

    public function test_task_files_are_checked_and_stored(): void
    {
        $task = $this->team1()->tasks()->where('title', 'Upload design document')->firstOrFail();

        $this->actingAs($this->aya())->post(route('work.tasks.files', $task->id), ['file' => UploadedFile::fake()->create('macro.docm', 10)])->assertSessionHasErrors('file');
        $this->actingAs($this->aya())->post(route('work.tasks.files', $task->id), ['file' => UploadedFile::fake()->create('design.pdf', 30, 'application/pdf')])->assertRedirect();
        $file = $task->attachments()->firstOrFail();
        $this->actingAs($this->aya())->get(route('work.files.show', $file->id))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_a_blocker_goes_to_the_ta_and_professor_and_flags_the_task(): void
    {
        Notification::fake();
        $team = $this->team1();
        $task = $team->tasks()->where('title', 'Submit API implementation')->firstOrFail();

        $this->actingAs($this->aya())->post(route('work.blockers.store', [$team->project_id, $team->id]), ['category' => 'academic', 'description' => 'too short'])->assertSessionHasErrors('description');
        $this->actingAs($this->aya())->post(route('work.blockers.store', [$team->project_id, $team->id]), [
            'category' => 'academic', 'description' => 'We don’t know which API style the rubric expects.', 'task_id' => $task->id,
        ])->assertRedirect();
        $blocker = Blocker::latest('id')->firstOrFail();
        $this->assertTrue($task->fresh()->blocked);
        Notification::assertSentTo([$this->lee(), $this->sara()], \App\Notifications\AcademicUpdate::class);

        // A student can't answer it; the TA can.
        $this->actingAs($this->aya())->post(route('work.blockers.answer', $blocker->id), ['action' => 'resolve'])->assertForbidden();
        $this->actingAs($this->sara())->post(route('work.blockers.answer', $blocker->id), ['action' => 'respond', 'response' => 'REST is fine.'])->assertRedirect();
        $this->assertSame('acknowledged', $blocker->fresh()->status);
        $this->actingAs($this->sara())->post(route('work.blockers.answer', $blocker->id), ['action' => 'resolve'])->assertRedirect();
        $this->assertSame('resolved', $blocker->fresh()->status);
        $this->assertFalse($task->fresh()->blocked);
    }

    public function test_chat_is_shared_with_supervisors_and_the_professor_can_broadcast(): void
    {
        Notification::fake();
        $team = $this->team1();
        $this->actingAs($this->sara())->post(route('work.messages.store', [$team->project_id, $team->id]), ['body' => 'Office hours moved to 2 PM.'])->assertRedirect();
        $this->actingAs($this->aya())->get(route('work.board', $team->project_id))->assertSee('Office hours moved to 2 PM.');

        // FR-34: only the professor broadcasts.
        $this->actingAs($this->aya())->post(route('work.broadcast', $team->project_id), ['body' => 'Hi all'])->assertForbidden();
        $this->actingAs($this->lee())->post(route('work.broadcast', $team->project_id), ['body' => 'Demo day is on December 2.'])->assertRedirect();
        $this->assertTrue(ProjectMessage::where('body', 'Demo day is on December 2.')->where('broadcast', true)->exists());
        Notification::assertSentTo($this->aya(), \App\Notifications\AcademicUpdate::class, fn ($n) => str_contains($n->message, 'Demo day'));

        // Another team sees the broadcast but not Team 1's chat.
        $other = $team->project->teams()->where('id', '!=', $team->id)->whereHas('members')->firstOrFail();
        $this->actingAs($other->members()->firstOrFail())->get(route('work.board', $team->project_id))
            ->assertSee('Demo day is on December 2.')->assertDontSee('Office hours moved to 2 PM.');
    }

    public function test_overdue_tasks_notify_the_assignee_and_leader_once_without_a_penalty(): void
    {
        Notification::fake();
        $board = app(TaskBoard::class);
        $first = $board->sweepOverdue();
        $this->assertGreaterThan(0, $first);
        $this->assertSame(0, $board->sweepOverdue());
        $research = $this->team1()->tasks()->where('title', 'Research summary')->firstOrFail();
        $this->assertNotNull($research->overdue_notified_at);
        $this->assertSame('in_progress', $research->status);
        Notification::assertSentTo($this->aya(), \App\Notifications\AcademicUpdate::class, fn ($n) => str_contains($n->message, 'Research summary') && str_contains($n->message, 'overdue'));
    }

    public function test_my_tasks_lists_the_students_own_tasks_with_filters(): void
    {
        $this->actingAs($this->aya())->get(route('student.tasks.index'))
            ->assertOk()->assertSee('Research summary')->assertSee('Upload design document')->assertDontSee('API contract');
        $this->get(route('student.tasks.index', ['show' => 'overdue']))->assertSee('Research summary')->assertDontSee('Submit API implementation');
        $this->get(route('student.projects.index'))->assertSee('Software Engineering Capstone')->assertSee('Campus Navigation App');
        $this->get(route('student.projects.index', ['kind' => 'Independent']))->assertSee('Campus Navigation App')->assertDontSee('Software Engineering Capstone');
        $this->get(route('student.projects.index', ['q' => 'campus']))->assertSee('Campus Navigation App')->assertDontSee('Software Engineering Capstone');
    }
}
