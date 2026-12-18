<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Completing, archiving, copying and editing a project, and reading your own records (FR-17 to FR-24, FR-48, FR-86). */
class ProjectLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $professor;

    private User $aya;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->professor = User::where('email', 'professor@demo.milestone.test')->firstOrFail();
        $this->aya = User::where('email', 'student@demo.milestone.test')->firstOrFail();
        $this->project = Project::where('title', 'Software Engineering Capstone')->firstOrFail();
    }

    public function test_the_professor_completes_a_project_and_it_becomes_read_only(): void
    {
        Notification::fake();
        $this->actingAs($this->professor)->post(route('professor.projects.complete', $this->project))->assertSessionHasErrors('confirmed');
        $this->post(route('professor.projects.complete', $this->project), ['confirmed' => 1])->assertSessionHasNoErrors();

        $project = $this->project->fresh();
        $this->assertSame('completed', $project->status);
        $this->assertTrue($project->retention_until->isSameDay(now()->addYear()));
        $this->assertDatabaseHas('audit_logs', ['action' => 'project.completed', 'subject_id' => $project->id]);
        Notification::assertSentTo($this->aya, AcademicUpdate::class);

        $team = $project->teams()->whereHas('members', fn ($q) => $q->where('users.id', $this->aya->id))->firstOrFail();
        $this->actingAs($this->aya)->get(route('work.board', $project))->assertOk();
        $this->post(route('work.messages.store', [$project, $team]), ['body' => 'One more thing'])->assertSessionHasErrors('project');
        $this->assertDatabaseMissing('project_messages', ['body' => 'One more thing']);
        $this->get(route('student.projects.index', ['kind' => 'Completed']))->assertSee($project->title);
    }

    public function test_only_the_owner_completes_archives_or_copies(): void
    {
        $other = User::factory()->create(['role' => 'Professor', 'status' => 'active']);
        foreach (['complete', 'archive', 'copy'] as $action) {
            $this->actingAs($other)->post(route('professor.projects.'.$action, $this->project), ['confirmed' => 1])->assertForbidden();
        }
        $this->actingAs($this->aya)->post(route('student.projects.archive', $this->project), ['confirmed' => 1])->assertForbidden();
        $this->assertSame('active', $this->project->fresh()->status);
    }

    public function test_archive_and_restore_keep_the_completed_state(): void
    {
        $this->actingAs($this->professor)->post(route('professor.projects.complete', $this->project), ['confirmed' => 1]);
        $this->post(route('professor.projects.archive', $this->project), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertSame('archived', $this->project->fresh()->status);
        $this->post(route('professor.projects.restore', $this->project))->assertSessionHasNoErrors();
        $this->assertSame('completed', $this->project->fresh()->status);
    }

    public function test_copying_takes_the_structure_and_moves_the_dates(): void
    {
        $course = Course::factory()->create([
            'professor_id' => $this->professor->id,
            'starts_on' => $this->project->course->starts_on->copy()->addDays(140), 'ends_on' => $this->project->course->ends_on->copy()->addDays(140),
        ]);
        $this->actingAs($this->professor)->post(route('professor.projects.copy', $this->project), ['course' => $course->id])->assertSessionHasNoErrors();

        $copy = Project::where('course_id', $course->id)->firstOrFail();
        $this->assertSame('draft', $copy->status);
        $this->assertNull($copy->published_at);
        $this->assertSame(0, $copy->teams()->count() + $copy->participants()->count());
        $this->assertSame($this->project->milestones->pluck('name')->all(), $copy->milestones->pluck('name')->all());
        $this->assertTrue($this->project->milestones[0]->due_at->copy()->addDays(140)->equalTo($copy->milestones[0]->due_at));
        $this->assertSame($this->project->criteria->count(), $copy->criteria->count());
    }

    public function test_the_wizard_saves_a_draft_by_itself_and_then_updates_the_same_draft(): void
    {
        $data = ['intent' => 'draft', 'submission_key' => 'auto-1', 'title' => 'Autosaved idea'];
        $first = $this->actingAs($this->professor)->postJson(route('professor.projects.store'), $data)->assertOk()->json();
        $this->putJson($first['action'], ['title' => 'Autosaved idea, longer'] + $data)->assertOk()->assertJsonPath('id', $first['id']);

        $this->assertSame(1, Project::where('title', 'like', 'Autosaved idea%')->count());
        $this->assertSame('draft', Project::findOrFail($first['id'])->status);
        $this->putJson($first['action'], ['title' => 'x'] + $data)->assertUnprocessable();
        $this->assertSame('Autosaved idea, longer', Project::findOrFail($first['id'])->title);
    }

    public function test_moving_a_published_deadline_later_tells_the_students(): void
    {
        Notification::fake();
        $this->actingAs($this->professor)->get(route('professor.projects.edit', $this->project))->assertOk()->assertSee('Save changes')->assertDontSee('Save as draft');
        $project = $this->project;
        $milestones = $project->milestones->map(fn ($m) => ['name' => $m->name, 'deadline' => $m->due_at->format('Y-m-d'), 'deliverable_types' => $m->deliverable_types, 'weight' => $m->weight])->all();
        $last = count($milestones) - 1;
        $data = [
            'intent' => 'publish', 'confirmed' => 1, 'title' => $project->title, 'course' => $project->course_id, 'description' => $project->description, 'goals' => $project->goals,
            'grade' => $project->total_grade, 'criteria' => $project->criteria->map(fn ($c) => ['name' => $c->name, 'points' => $c->max_points])->all(),
            'team_min' => $project->team_min, 'team_max' => $project->team_max, 'team_deadline' => $project->formation_deadline->format('Y-m-d'),
            'leftover' => $project->leftover_mode === 'manual' ? 'Professor decides' : 'Random placement',
        ];
        $earlier = $milestones;
        $earlier[$last]['deadline'] = $project->milestones[$last]->due_at->copy()->subDay()->format('Y-m-d');
        $this->put(route('professor.projects.update', $project), ['milestones' => $earlier] + $data)->assertSessionHasErrors("milestones.{$last}.deadline");

        $milestones[$last]['deadline'] = $project->milestones[$last]->due_at->copy()->addDay()->format('Y-m-d');
        $this->put(route('professor.projects.update', $project), ['milestones' => $milestones] + $data)->assertSessionHasNoErrors();
        Notification::assertSentTo($this->aya, AcademicUpdate::class, fn ($notice) => $notice->category === 'deadlines' && str_contains($notice->message, 'is now due'));
    }

    public function test_any_student_creates_an_independent_project_and_its_leader_archives_it(): void
    {
        $this->actingAs($this->aya)->get(route('student.projects.create'))->assertOk();
        $this->post(route('student.projects.store'), ['title' => 'Study planner'])->assertSessionHasNoErrors();
        $project = Project::where('title', 'Study planner')->firstOrFail();
        $this->post(route('student.projects.archive', $project), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertSame('archived', $project->fresh()->status);
        $this->get(route('student.projects.show', $project))->assertOk()->assertSee('Restore project');
        $this->post(route('student.projects.restore', $project))->assertSessionHasNoErrors();
        $this->assertSame('active', $project->fresh()->status);
    }

    public function test_a_removed_student_reads_only_their_own_records(): void
    {
        $team = $this->project->teams()->whereHas('members', fn ($q) => $q->where('users.id', $this->aya->id))->firstOrFail();
        Task::create(['team_id' => $team->id, 'assignee_id' => $this->aya->id, 'title' => 'Interview notes', 'status' => 'done', 'due_at' => now(), 'completed_at' => now()]);
        $mate = $team->members()->where('users.id', '!=', $this->aya->id)->firstOrFail();
        Task::create(['team_id' => $team->id, 'assignee_id' => $mate->id, 'title' => 'Somebody else’s work', 'status' => 'done', 'due_at' => now(), 'completed_at' => now()]);
        $this->actingAs($this->aya)->get(route('student.projects.records', $this->project))->assertOk()->assertSee('Your contribution')->assertSee('Interview notes')->assertDontSee('Somebody else’s work');

        $team->update(['leader_id' => $mate->id]);
        $team->members()->detach($this->aya->id);
        $this->project->participants()->detach($this->aya->id);
        $this->project->course->members()->detach($this->aya->id);
        $this->get(route('student.projects.index'))->assertSee('Projects you left');
        $this->get(route('student.projects.records', $this->project))->assertOk()->assertSee('Interview notes')->assertDontSee('Somebody else’s work');
        $this->get(route('work.board', $this->project))->assertForbidden();

        $this->project->update(['retention_until' => now()->subDay()]);
        $this->get(route('student.projects.records', $this->project))->assertNotFound();
    }
}
