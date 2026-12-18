<?php

namespace Tests\Feature;

use App\Models\AssistantSource;
use App\Models\Project;
use App\Models\Semester;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Permanent deletion, restoring, students added by email, and the task board's markup (FR-20, 24, 27, 28, 53). */
class ProjectRecordsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->project = Project::where('title', 'Software Engineering Capstone')->firstOrFail();
    }

    private function user(string $name): User
    {
        return User::where('email', $name.'@demo.milestone.test')->firstOrFail();
    }

    public function test_deleting_a_project_for_good_removes_everything_in_it_and_nothing_else(): void
    {
        $team = $this->project->teams()->firstOrFail();
        $team->tasks()->first()?->comments()->create(['user_id' => $team->leader_id, 'body' => 'Done']);
        DB::table('blockers')->insert(['team_id' => $team->id, 'reported_by' => $team->leader_id, 'category' => 'technical', 'description' => str_repeat('x', 30), 'created_at' => now(), 'updated_at' => now()]);
        AssistantSource::create(['kind' => 'instructions', 'project_id' => $this->project->id, 'course_id' => $this->project->course_id, 'title' => 'Instructions', 'text' => 'x', 'revision' => 'r1', 'state' => 'ready', 'approved_at' => now()]);
        $deadline = DB::table('team_deadlines')->insertGetId(['team_id' => $team->id, 'milestone_id' => $this->project->milestones()->firstOrFail()->id, 'due_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('deadline_changes')->insert(['team_deadline_id' => $deadline, 'actor_id' => $this->user('professor')->id, 'original_due_at' => now(), 'previous_due_at' => now(), 'new_due_at' => now(), 'reason' => 'Illness', 'email_reference' => 'Email']);
        $others = Project::whereKeyNot($this->project->id)->count();
        $audit = DB::table('audit_logs')->count();

        DB::transaction(fn () => $this->project->deleteWithRecords());

        $this->assertDatabaseMissing('projects', ['id' => $this->project->id]);
        foreach (['teams', 'milestones', 'rubric_criteria', 'project_user', 'attachments', 'project_messages', 'assistant_sources'] as $table) {
            $this->assertSame(0, DB::table($table)->where('project_id', $this->project->id)->count(), $table);
        }
        foreach (['tasks', 'submissions', 'blockers', 'team_user', 'leave_requests', 'team_deadlines'] as $table) {
            $this->assertSame(0, DB::table($table)->where('team_id', $team->id)->count(), $table);
        }
        $this->assertFalse(DB::table('deadline_changes')->where('team_deadline_id', $deadline)->exists());
        $this->assertSame($others, Project::count());
        $this->assertSame($audit, DB::table('audit_logs')->count());
    }

    public function test_restoring_a_draft_does_not_publish_it(): void
    {
        $draft = Project::create(['type' => 'academic', 'title' => 'Never started', 'status' => 'draft', 'professor_id' => $this->user('professor')->id]);
        $draft->delete();
        $this->actingAs($this->user('admin'))->postJson(route('admin.api.projects.restore', $draft->id), ['confirmed' => true])->assertOk();
        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_the_admin_course_list_is_fresh_after_a_change(): void
    {
        $semester = Semester::firstOrFail();
        $this->actingAs($this->user('admin'))->getJson(route('admin.api.academic.index'))->assertOk()->assertJsonFragment(['name' => $semester->name]);
        $this->patchJson(route('admin.api.semesters.update', $semester), ['name' => 'Renamed term', 'starts_on' => $semester->starts_on->format('Y-m-d'), 'ends_on' => $semester->ends_on->format('Y-m-d'), 'status' => $semester->status])->assertOk();
        $this->getJson(route('admin.api.academic.index'))->assertJsonFragment(['name' => 'Renamed term']);
    }

    public function test_students_can_be_added_by_email_and_the_admin_hears_about_unknown_ones(): void
    {
        Notification::fake();
        $professor = $this->user('professor');
        $student = $this->user('student');
        $form = [
            'intent' => 'draft', 'title' => 'Roster check', 'course' => $this->project->course_id,
            'student_emails' => strtoupper($student->email)."\nnobody@university.edu, nobody@university.edu",
            'milestones' => [['name' => 'Proposal', 'description' => 'Two pages on the problem.', 'deadline' => '', 'deliverable' => 'PDF report', 'weight' => '']],
        ];
        // Autosave must not tell the Admin about a half-typed address.
        $this->actingAs($professor)->postJson(route('professor.projects.store'), $form)->assertOk();
        Notification::assertNothingSent();

        $this->post(route('professor.projects.store'), [...$form, 'title' => 'Roster check two'])->assertSessionHasNoErrors()->assertSessionHas('unknown_students', 'nobody@university.edu');
        $project = Project::where('title', 'Roster check two')->firstOrFail();
        $this->assertSame([$student->id], $project->students()->pluck('users.id')->all());
        $this->assertSame('Two pages on the problem.', $project->milestones()->first()->description);
        Notification::assertSentTo($this->user('admin'), AcademicUpdate::class, fn ($news) => str_contains($news->message, 'nobody@university.edu'));
    }

    public function test_the_board_offers_dragging_and_the_panel_only_where_a_move_is_allowed(): void
    {
        $team = $this->project->teams()->whereHas('members', fn ($query) => $query->where('users.id', $this->user('student')->id))->firstOrFail();
        $task = $team->tasks()->create(['title' => 'Write the test plan', 'assignee_id' => $this->user('student')->id, 'creator_id' => $this->user('professor')->id, 'due_at' => now()->addWeek(), 'status' => 'to_do', 'priority' => 'medium', 'official' => true]);
        $this->actingAs($this->user('student'))->get(route('work.board', $this->project))->assertOk()
            ->assertSee('data-task-card="'.$task->id.'" draggable="true"', false)->assertSee('data-task-panel', false);
        $this->get(route('work.tasks.show', $task))->assertOk()->assertSee('Start work when you’re ready.')->assertSee('data-drop-name', false);

        $task->update(['status' => 'done']);
        $this->get(route('work.board', $this->project))->assertSee('data-task-card="'.$task->id.'" draggable="false"', false);
        $this->get(route('work.tasks.show', $task))->assertSee('Nothing. This task is done.');
    }
}
