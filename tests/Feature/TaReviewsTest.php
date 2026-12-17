<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Attachment;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionVersion;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaReviewsTest extends TestCase
{
    use RefreshDatabase;

    private User $ta;

    private User $student;

    private User $professor;

    private Submission $submission;

    private SubmissionVersion $version;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->ta = User::factory()->create(['role' => 'TA', 'status' => 'active']);
        $this->student = User::factory()->create(['role' => 'Student', 'status' => 'active']);
        $this->professor = User::factory()->create(['role' => 'Professor', 'status' => 'active']);
        $course = Course::create([
            'professor_id' => $this->professor->id,
            'code' => 'CS 501',
            'name' => 'Review Workflow',
            'semester' => 'Fall 2026',
            'starts_on' => '2026-08-30',
            'ends_on' => '2026-12-24',
        ]);
        $project = Project::create([
            'course_id' => $course->id,
            'professor_id' => $this->professor->id,
            'title' => 'Review Project',
            'status' => 'active',
        ]);
        $team = Team::create(['project_id' => $project->id, 'name' => 'Private Review Team']);
        $milestone = Milestone::create(['project_id' => $project->id, 'name' => 'Design Review', 'due_at' => now()->addDay()]);
        $this->submission = Submission::create(['team_id' => $team->id, 'milestone_id' => $milestone->id]);
        $this->version = SubmissionVersion::create([
            'submission_id' => $this->submission->id,
            'number' => 1,
            'submitter_id' => $this->student->id,
            'submitted_at' => now(),
        ]);

        $course->taAssignments()->attach($this->ta->id, ['role' => 'ta']);
        $project->assignedTAs()->attach($this->ta->id, ['permission' => 'comment']);
        $team->members()->attach($this->student->id, ['role' => 'leader']);
    }

    public function test_review_queue_only_shows_projects_currently_assigned_to_the_ta(): void
    {
        $this->actingAs($this->ta)->get(route('ta.reviews'))
            ->assertOk()
            ->assertSee('Private Review Team');

        $otherTa = User::factory()->create(['role' => 'TA', 'status' => 'active']);
        $this->actingAs($otherTa)->get(route('ta.reviews'))
            ->assertOk()
            ->assertDontSee('Private Review Team');
    }

    public function test_comment_only_ta_can_send_feedback_and_notify_the_team_and_professor(): void
    {
        $this->actingAs($this->ta)->post(route('ta.reviews.store'), [
            'submission_id' => $this->submission->id,
            'version_id' => $this->version->id,
            'revision' => 1,
            'action' => 'send',
            'feedback' => 'Please clarify the design rationale.',
        ])->assertRedirect(route('ta.reviews', ['submission' => $this->submission->id]));

        $this->assertDatabaseHas('submission_reviews', [
            'submission_id' => $this->submission->id,
            'submission_version_id' => $this->version->id,
            'reviewer_id' => $this->ta->id,
            'action' => 'comment',
            'feedback' => 'Please clarify the design rationale.',
        ]);
        $this->assertDatabaseHas('submissions', ['id' => $this->submission->id, 'status' => 'submitted', 'revision' => 2]);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->ta->id, 'action' => 'submission.review.comment']);
    }

    public function test_comment_only_ta_cannot_request_resubmission_or_assign_a_grade(): void
    {
        $this->actingAs($this->ta)->post(route('ta.reviews.store'), [
            'submission_id' => $this->submission->id,
            'version_id' => $this->version->id,
            'revision' => 1,
            'action' => 'request',
            'feedback' => 'Please revise and resubmit this design.',
            'grade' => 95,
        ])->assertSessionHasErrors(['grade']);

        $this->assertDatabaseCount('submission_reviews', 0);
        $this->assertDatabaseHas('submissions', ['id' => $this->submission->id, 'status' => 'submitted', 'revision' => 1]);
    }

    public function test_full_review_ta_can_request_resubmission_but_cannot_submit_grades(): void
    {
        $this->submission->team->project->assignedTAs()->updateExistingPivot($this->ta->id, ['permission' => 'review']);

        $this->actingAs($this->ta)->post(route('ta.reviews.store'), [
            'submission_id' => $this->submission->id,
            'version_id' => $this->version->id,
            'revision' => 1,
            'action' => 'request',
            'feedback' => 'Please revise the testing section and resubmit.',
        ])->assertRedirect();

        $this->assertDatabaseHas('submission_reviews', ['submission_id' => $this->submission->id, 'action' => 'needs_resubmission']);
        $this->assertDatabaseHas('submissions', ['id' => $this->submission->id, 'status' => 'needs_resubmission', 'revision' => 2]);
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_unassigned_ta_cannot_post_a_review(): void
    {
        $otherTa = User::factory()->create(['role' => 'TA', 'status' => 'active']);

        $this->actingAs($otherTa)->post(route('ta.reviews.store'), [
            'submission_id' => $this->submission->id,
            'version_id' => $this->version->id,
            'revision' => 1,
            'action' => 'send',
            'feedback' => 'Unauthorized feedback.',
        ])->assertForbidden();

        $this->assertDatabaseCount('submission_reviews', 0);
    }

    public function test_stale_review_revision_is_rejected_without_writing_history(): void
    {
        $this->actingAs($this->ta)->post(route('ta.reviews.store'), [
            'submission_id' => $this->submission->id,
            'version_id' => $this->version->id,
            'revision' => 2,
            'action' => 'send',
            'feedback' => 'Stale feedback.',
        ])->assertConflict();

        $this->assertDatabaseCount('submission_reviews', 0);
        $this->assertDatabaseHas('submissions', ['id' => $this->submission->id, 'revision' => 1]);
    }

    public function test_assigned_ta_can_download_a_version_attachment_safely(): void
    {
        $content = 'submission attachment bytes';
        $attachment = Attachment::create([
            'project_id' => $this->submission->team->project_id,
            'submission_version_id' => $this->version->id,
            'uploader_id' => $this->student->id,
            'name' => 'design-notes.txt',
            'mime_type' => 'text/plain',
            'byte_size' => strlen($content),
            'sha256' => hash('sha256', $content),
            'content' => $content,
        ]);

        $this->actingAs($this->ta)->get(route('ta.reviews.attachments.download', $attachment))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Disposition', 'attachment; filename="design-notes.txt"')
            ->assertContent($content);
    }

    public function test_unassigned_ta_cannot_download_a_submission_attachment(): void
    {
        $attachment = Attachment::create([
            'project_id' => $this->submission->team->project_id,
            'submission_version_id' => $this->version->id,
            'uploader_id' => $this->student->id,
            'name' => 'design-notes.txt',
            'mime_type' => 'text/plain',
            'byte_size' => 4,
            'sha256' => hash('sha256', 'data'),
            'content' => 'data',
        ]);
        $otherTa = User::factory()->create(['role' => 'TA', 'status' => 'active']);

        $this->actingAs($otherTa)->get(route('ta.reviews.attachments.download', $attachment))
            ->assertForbidden();
    }
}