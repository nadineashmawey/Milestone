<?php

namespace Tests\Feature;

use App\Jobs\SendAnnouncementDelivery;
use App\Models\Announcement;
use App\Models\AnnouncementDelivery;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Project;
use App\Models\ProjectTaPermission;
use App\Models\User;
use App\Support\AcademicAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use LogicException;
use Tests\TestCase;

class PhaseTwoProjectTaWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $professor;

    private User $ta;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'Admin', 'status' => 'active']);
        $this->professor = User::factory()->create(['role' => 'Professor', 'status' => 'active']);
        $this->ta = User::factory()->create(['role' => 'TA', 'status' => 'active']);
        $course = Course::factory()->create();
        $this->project = Project::create([
            'course_id' => $course->id, 'professor_id' => $this->professor->id,
            'type' => 'academic', 'title' => 'Capstone', 'status' => 'active',
        ]);
    }

    public function test_admin_transfers_and_completes_project_with_retention(): void
    {
        $newProfessor = User::factory()->create(['role' => 'Professor']);
        $this->actingAs($this->admin)->postJson(route('admin.api.projects.transfer', $this->project), [
            'professor_id' => $newProfessor->id, 'reason' => 'The original professor has left the university.',
        ])->assertOk()->assertJsonPath('professor_id', $newProfessor->id);

        $this->actingAs($this->admin)->postJson(route('admin.api.projects.complete', $this->project), ['confirmed' => true])
            ->assertOk()->assertJsonPath('status', 'completed');
        $this->assertNotNull($this->project->fresh()->retention_until);
        $this->assertDatabaseHas('project_ownership_transfers', ['project_id' => $this->project->id, 'to_professor_id' => $newProfessor->id]);
    }

    public function test_comment_only_ta_cannot_record_an_outcome_or_grade(): void
    {
        ProjectTaPermission::create([
            'project_id' => $this->project->id, 'ta_id' => $this->ta->id,
            'permission' => 'comment_only', 'assigned_by' => $this->professor->id,
        ]);
        $this->actingAs($this->ta)->postJson(route('ta.api.reviews.store'), [
            'project_id' => $this->project->id, 'feedback' => 'Please explain this decision.',
            'outcome' => 'reviewed', 'status' => 'submitted',
        ])->assertForbidden();

        $this->actingAs($this->ta)->postJson(route('ta.api.reviews.store'), [
            'project_id' => $this->project->id, 'feedback' => 'Useful feedback.',
            'status' => 'submitted', 'grade' => 45,
        ])->assertUnprocessable();
    }

    public function test_full_review_ta_can_create_tasks_reviews_and_issues_but_loses_access_when_revoked(): void
    {
        ProjectTaPermission::create([
            'project_id' => $this->project->id, 'ta_id' => $this->ta->id,
            'permission' => 'full_review', 'assigned_by' => $this->professor->id,
        ]);
        $this->actingAs($this->ta)->postJson(route('ta.api.tasks.store'), [
            'project_id' => $this->project->id, 'title' => 'Review the ERD',
            'description' => 'Check all relationships and cardinalities.', 'priority' => 'high',
        ])->assertCreated();
        $this->actingAs($this->ta)->postJson(route('ta.api.reviews.store'), [
            'project_id' => $this->project->id, 'feedback' => 'The ERD is ready after revisions.',
            'outcome' => 'reviewed', 'status' => 'submitted',
        ])->assertCreated();
        $this->actingAs($this->ta)->postJson(route('ta.api.issues.store'), [
            'project_id' => $this->project->id, 'title' => 'Repository unavailable',
            'description' => 'The assigned team repository cannot be opened.', 'priority' => 'medium',
        ])->assertCreated();

        $this->actingAs($this->admin)->deleteJson(route('admin.api.projects.ta.revoke', [$this->project, $this->ta]))->assertOk();
        $this->actingAs($this->ta)->postJson(route('ta.api.tasks.store'), [
            'project_id' => $this->project->id, 'title' => 'Another task',
            'description' => 'This should be forbidden after revocation.', 'priority' => 'low',
        ])->assertForbidden();
    }

    public function test_ta_can_accept_a_persistent_project_invitation(): void
    {
        $response = $this->actingAs($this->admin)->postJson(route('admin.api.projects.ta.invite', $this->project), [
            'ta_id' => $this->ta->id, 'permission' => 'comment_only',
        ])->assertCreated();

        $this->actingAs($this->ta)->postJson(route('ta.api.invitations.respond', $response->json('id')), [
            'decision' => 'accepted',
        ])->assertOk()->assertJsonPath('status', 'accepted');

        $this->assertDatabaseHas('project_ta_permissions', [
            'project_id' => $this->project->id, 'ta_id' => $this->ta->id, 'permission' => 'comment_only',
        ]);
    }

    public function test_announcement_is_persisted_and_email_is_queued(): void
    {
        Queue::fake();
        User::factory()->create(['role' => 'Student', 'status' => 'active']);
        $this->actingAs($this->admin)->postJson(route('admin.announcements.store'), [
            'title' => 'Deadline reminder', 'message' => 'Submit before Thursday.',
            'audiences' => ['Students'], 'channels' => ['In-app', 'Email'], 'delivery' => 'now',
        ])->assertCreated()->assertJsonPath('announcement.email_delivery', 'Queued for university email delivery');

        $announcement = Announcement::firstOrFail();
        $this->assertDatabaseHas('announcement_deliveries', ['announcement_id' => $announcement->id, 'channel' => 'email', 'status' => 'pending']);
        Queue::assertPushed(SendAnnouncementDelivery::class);
    }

    public function test_in_app_announcement_appears_for_the_admin_recipient(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.announcements.store'), [
            'title' => 'Admin service notice',
            'message' => 'The maintenance window starts at 5 PM.',
            'audiences' => ['Admins'],
            'channels' => ['In-app'],
            'delivery' => 'now',
        ])->assertCreated();

        $this->actingAs($this->admin)->get(route('notifications'))
            ->assertOk()
            ->assertSee('Admin service notice')
            ->assertSee('The maintenance window starts at 5 PM.');

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Admin service notice');
    }

    public function test_scheduled_in_app_announcement_stays_pending_until_its_job_runs(): void
    {
        Queue::fake();
        $this->actingAs($this->admin)->postJson(route('admin.announcements.store'), [
            'title' => 'Scheduled notice', 'message' => 'Visible later.',
            'audiences' => ['Admins'], 'channels' => ['In-app'], 'delivery' => 'schedule',
            'schedule_time' => now()->addHour()->toIso8601String(),
        ])->assertCreated();

        $delivery = AnnouncementDelivery::firstOrFail();
        $this->assertSame('pending', $delivery->status);
        $this->assertNull($delivery->delivered_at);
        Queue::assertPushed(SendAnnouncementDelivery::class);
        $this->actingAs($this->admin)->get(route('notifications'))->assertDontSee('Scheduled notice');
    }

    public function test_admin_can_persist_read_and_dismissed_notification_state(): void
    {
        $announcement = Announcement::factory()->create(['created_by' => $this->admin->id]);
        $delivery = AnnouncementDelivery::create([
            'announcement_id' => $announcement->id, 'recipient_id' => $this->admin->id,
            'channel' => 'in_app', 'status' => 'sent', 'delivered_at' => now(),
        ]);

        $this->actingAs($this->admin)->patchJson(route('notifications.read', $delivery))->assertOk();
        $this->assertNotNull($delivery->fresh()->read_at);
        $this->actingAs($this->admin)->deleteJson(route('notifications.dismiss', $delivery))->assertNoContent();
        $this->assertNotNull($delivery->fresh()->dismissed_at);
        $this->actingAs($this->admin)->get(route('notifications'))->assertDontSee($announcement->title);
    }

    public function test_audit_records_cannot_be_updated_or_deleted(): void
    {
        $log = AuditLog::record($this->admin, 'security.test');
        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_admin_ta_access_is_the_same_access_the_review_pages_check(): void
    {
        $url = route('admin.api.projects.ta.assign', $this->project);
        $this->actingAs($this->admin)->postJson($url, ['ta_id' => $this->ta->id, 'permission' => 'full_review'])->assertCreated();

        $this->assertTrue(AcademicAccess::reads($this->ta, $this->project->fresh()));
        $this->assertDatabaseHas('project_user', ['project_id' => $this->project->id, 'user_id' => $this->ta->id, 'permission' => 'review']);

        $this->actingAs($this->admin)->deleteJson(route('admin.api.projects.ta.revoke', [$this->project, $this->ta]))->assertOk();

        $this->assertFalse(AcademicAccess::reads($this->ta, $this->project->fresh()));
    }

    public function test_a_ta_with_project_access_can_never_edit_the_project(): void
    {
        ProjectTaPermission::create([
            'project_id' => $this->project->id, 'ta_id' => $this->ta->id,
            'permission' => 'full_review', 'assigned_by' => $this->professor->id,
        ]);

        $this->assertTrue($this->ta->can('view', $this->project));
        $this->assertFalse($this->ta->can('update', $this->project));
        $this->assertTrue($this->professor->can('update', $this->project));
    }

    public function test_a_course_the_admin_creates_is_open_to_its_professor(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.api.courses.store'), [
            'code' => 'SE 301', 'name' => 'Software Design', 'default_capacity' => 30, 'project_allowance' => 2,
            'professor_ids' => [$this->professor->id],
        ])->assertCreated();

        $this->assertTrue(Course::forProfessor($this->professor)->where('code', 'SE 301')->exists());
    }
}
