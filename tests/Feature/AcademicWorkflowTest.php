<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Course;
use App\Models\DeadlineChange;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Submission;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use App\Services\DeadlineService;
use App\Services\RiskService;
use App\Services\SubmissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AcademicWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $professor;

    private User $student;

    private User $other;

    private Project $project;

    private Team $team;

    private Milestone $milestone;

    protected function setUp(): void
    {
        parent::setUp();
        config(['demo.enabled' => false]);
        Notification::fake();
        $this->travelTo(now()->setDate(2026, 12, 17)->startOfDay());
        $this->professor = User::factory()->create(['role' => 'Professor']);
        $this->student = User::factory()->create(['role' => 'Student']);
        $this->other = User::factory()->create(['role' => 'Professor']);
        $course = Course::create(['professor_id' => $this->professor->id, 'code' => 'CS 101', 'name' => 'Software',
            'semester' => 'Fall 2026', 'starts_on' => '2026-09-01', 'ends_on' => '2027-01-31']);
        $course->members()->attach($this->student, ['role' => 'student']);
        $this->project = Project::create(['course_id' => $course->id, 'professor_id' => $this->professor->id,
            'type' => 'academic', 'title' => 'Test project', 'status' => 'active', 'total_grade' => 100]);
        $this->milestone = $this->project->milestones()->create(['name' => 'Report', 'due_at' => now()->addDays(5), 'weight' => 100]);
        $this->team = $this->project->teams()->create(['name' => 'Team A', 'leader_id' => $this->student->id]);
        $this->team->members()->attach($this->student);
    }

    private function upload(): Submission
    {
        $this->actingAs($this->student)->post(route('student.milestone-submissions.store'), [
            'team_id' => $this->team->id, 'milestone_id' => $this->milestone->id,
            'files' => [UploadedFile::fake()->createWithContent('report.txt', 'A real version of the report.')],
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Submission::firstOrFail();
    }

    private function review(Submission $submission, array $changes = []): array
    {
        return array_replace(['action' => 'finalize', 'revision' => $submission->revision,
            'version_id' => $submission->versions()->latest('number')->first()->id,
            'grade' => 80.5, 'confirmed' => 1, 'feedback' => 'Well supported result.'], $changes);
    }

    public function test_all_five_pages_require_a_real_login_even_with_demo_enabled(): void
    {
        config(['demo.enabled' => true]);
        foreach (['courses.index', 'projects.create', 'submissions.index', 'risk-radar.index', 'extensions.index'] as $route) {
            $this->get(route('professor.'.$route))->assertRedirect(route('login'));
        }
    }

    public function test_professor_pages_render_live_empty_states_and_owned_records(): void
    {
        $this->actingAs($this->professor);
        foreach (['courses.index', 'projects.create', 'submissions.index', 'risk-radar.index', 'extensions.index'] as $route) {
            $this->get(route('professor.'.$route))->assertOk();
        }
        $this->get(route('professor.courses.index'))->assertSee($this->student->name)->assertDontSee('Sample roster preview');
        $this->actingAs($this->other)->get(route('professor.courses.index'))->assertDontSee('CS 101');
        $this->get(route('professor.extensions.index'))->assertDontSee('Team A');
    }

    public function test_roster_export_is_scoped_and_csv_formula_cells_are_escaped(): void
    {
        $this->student->update(['name' => '=DANGEROUS()']);
        $response = $this->actingAs($this->professor)->get(route('professor.courses.export', $this->project->course));
        $response->assertOk();
        $this->assertStringContainsString("'=DANGEROUS()", $response->streamedContent());
        $this->actingAs($this->other)->get(route('professor.courses.export', $this->project->course))->assertForbidden();
    }

    public function test_upload_stores_binary_content_versions_and_authorized_downloads(): void
    {
        $submission = $this->upload();
        $this->upload();
        $this->assertSame([1, 2], $submission->versions()->pluck('number')->all());
        $file = Attachment::firstOrFail();
        $this->assertSame('A real version of the report.', $file->content);
        $this->actingAs($this->professor)->get(route('academic.files.show', $file))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('professor.submissions.show', $submission))->assertOk()->assertSee('Version 2');
        $this->actingAs($this->other)->get(route('academic.files.show', $file))->assertForbidden();
        $outsider = User::factory()->create(['role' => 'Student']);
        $this->actingAs($outsider)->get(route('academic.files.show', $file))->assertForbidden();
        $this->actingAs($this->student)->get(route('student.milestone-submissions.index'))->assertOk()->assertSee('report.txt');
    }

    public function test_nonleader_and_cross_project_uploads_are_rejected(): void
    {
        $this->team->update(['leader_id' => null]);
        $this->actingAs($this->student)->post(route('student.milestone-submissions.store'), [
            'team_id' => $this->team->id, 'milestone_id' => $this->milestone->id, 'links' => ['https://example.com/report'],
        ])->assertForbidden();
        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_deadline_is_enforced_and_an_extension_reopens_submissions(): void
    {
        $this->milestone->update(['due_at' => now()->subDay()]);
        $late = fn () => $this->actingAs($this->student)->post(route('student.milestone-submissions.store'), [
            'team_id' => $this->team->id, 'milestone_id' => $this->milestone->id, 'links' => ['https://example.com/report'],
        ]);

        // FR-61: nothing is accepted after the deadline, not even a first version.
        $late()->assertSessionHasErrors('milestone_id');
        $this->assertDatabaseCount('submission_versions', 0);

        $this->extend()->assertSessionHasNoErrors();
        $this->upload();
    }

    private function extend(array $changes = [])
    {
        return $this->actingAs($this->professor)->post(route('professor.extensions.store'), array_replace([
            'team_id' => $this->team->id, 'milestone_id' => $this->milestone->id,
            'due_at' => now()->addDays(8)->toDateTimeString(),
            'expected_due_at' => app(DeadlineService::class)->effective($this->team, $this->milestone)->toDateTimeString(),
            'reason' => 'Approved accommodation requested by email.', 'email_reference' => 'Student email dated Dec 17', 'confirmed' => 1,
        ], $changes));
    }

    public function test_extension_changes_only_selected_team_and_preserves_every_previous_date(): void
    {
        $otherTeam = $this->project->teams()->create(['name' => 'Team B']);
        $original = $this->milestone->due_at->copy();
        $this->extend()->assertSessionHasNoErrors();
        $this->extend(['due_at' => now()->addDays(10)->toDateTimeString()])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('deadline_changes', 2);
        $changes = DeadlineChange::orderBy('id')->get();
        $this->assertTrue($changes[0]->original_due_at->equalTo($original));
        $this->assertTrue($changes[1]->previous_due_at->equalTo($changes[0]->new_due_at));
        $this->assertTrue(app(DeadlineService::class)->effective($otherTeam, $this->milestone)->equalTo($original));
        Notification::assertSentTo($this->student, AcademicUpdate::class);
        Notification::assertNotSentTo($this->other, AcademicUpdate::class);
    }

    public function test_unauthorized_stale_and_invalid_extension_requests_do_not_write(): void
    {
        $this->extend(['due_at' => now()->subDay()->toDateTimeString()])->assertSessionHasErrors('due_at');
        $this->extend(['expected_due_at' => now()->toDateTimeString()])->assertSessionHasErrors('due_at');
        $this->extend(['confirmed' => 0])->assertSessionHasErrors('confirmed');
        $this->assertDatabaseCount('deadline_changes', 0);
        $this->actingAs($this->other)->post(route('professor.extensions.store'), [
            'team_id' => $this->team->id, 'milestone_id' => $this->milestone->id,
            'due_at' => now()->addDays(8), 'expected_due_at' => $this->milestone->due_at,
            'reason' => 'This belongs to someone else.', 'email_reference' => 'email', 'confirmed' => 1,
        ])->assertForbidden();
    }

    public function test_finalized_grades_cannot_be_overwritten_or_resubmitted(): void
    {
        $submission = $this->upload();
        $data = $this->review($submission);
        $this->actingAs($this->professor)->post(route('professor.submissions.review', $submission), $data)->assertSessionHasNoErrors();
        $this->post(route('professor.submissions.review', $submission), array_replace($data, ['grade' => 20]))->assertSessionHasErrors('action');
        $this->assertSame('80.5', $submission->fresh()->grade);
        $this->extend()->assertSessionHasErrors('milestone_id');
        $this->actingAs($this->student)->post(route('student.milestone-submissions.store'), [
            'team_id' => $this->team->id, 'milestone_id' => $this->milestone->id, 'links' => ['https://example.com/report'],
        ])->assertSessionHasErrors('milestone_id');
    }

    public function test_stale_review_and_grades_above_maximum_are_rejected(): void
    {
        $submission = $this->upload();
        $this->actingAs($this->professor)->post(route('professor.submissions.review', $submission), $this->review($submission, ['revision' => 9]))->assertSessionHasErrors('revision');
        $this->post(route('professor.submissions.review', $submission), $this->review($submission, ['grade' => 101]))->assertSessionHasErrors('grade');
        $this->assertDatabaseCount('submission_reviews', 0);
    }

    public function test_a_second_user_cannot_overwrite_a_review_saved_from_the_same_revision(): void
    {
        $submission = $this->upload();
        $ta = User::factory()->create(['role' => 'TA']);
        $this->project->course->members()->attach($ta, ['role' => 'ta']);
        $this->project->participants()->attach($ta, ['permission' => 'review']);
        $staleProfessorReview = $this->review($submission, [
            'action' => 'approve',
            'grade' => null,
            'feedback' => 'Professor decision prepared before the TA saved.',
        ]);

        $this->actingAs($ta)->post(route('ta.submissions.review', $submission), $this->review($submission, [
            'action' => 'reviewed',
            'grade' => null,
            'feedback' => 'TA review saved first.',
        ]))->assertSessionHasNoErrors();

        $this->actingAs($this->professor)
            ->post(route('professor.submissions.review', $submission), $staleProfessorReview)
            ->assertSessionHasErrors('revision');

        $this->assertDatabaseCount('submission_reviews', 1);
        $this->assertSame('TA reviewed', $submission->fresh()->status);
        $this->assertSame('TA review saved first.', $submission->reviews()->sole()->feedback);
    }

    public function test_rubric_is_scaled_and_adjustments_need_member_evidence(): void
    {
        $criterion = $this->project->criteria()->create(['name' => 'Quality', 'max_points' => 100]);
        $this->milestone->update(['weight' => 40]);
        $submission = $this->upload();
        $this->actingAs($this->professor)->post(route('professor.submissions.review', $submission), $this->review($submission, [
            'grade' => null, 'scores' => [$criterion->id => 75], 'adjustments' => [$this->other->id => ['amount' => 1, 'reason' => 'Not a member']],
        ]))->assertSessionHasErrors('adjustments');
        $this->post(route('professor.submissions.review', $submission), $this->review($submission, [
            'grade' => null, 'scores' => [$criterion->id => 75], 'adjustments' => [$this->student->id => ['amount' => -1, 'reason' => 'Evidence reviewed with student']],
        ]))->assertSessionHasNoErrors();
        $this->assertSame('30.0', $submission->fresh()->grade);
    }

    public function test_ta_needs_course_and_project_access_and_cannot_score(): void
    {
        $submission = $this->upload();
        $ta = User::factory()->create(['role' => 'TA']);
        $this->project->course->members()->attach($ta, ['role' => 'ta']);
        $data = $this->review($submission, ['action' => 'reviewed', 'grade' => null]);
        $this->actingAs($ta)->post(route('ta.submissions.review', $submission), $data)->assertForbidden();
        $this->project->participants()->attach($ta, ['permission' => 'review']);
        $this->post(route('ta.submissions.review', $submission), $data)->assertSessionHasNoErrors();
        $submission->refresh();
        $this->post(route('ta.submissions.review', $submission), $this->review($submission))->assertForbidden();
        $this->post(route('ta.submissions.review', $submission), $this->review($submission, ['action' => 'reviewed']))->assertForbidden();
        $this->project->course->members()->detach($ta);
        $this->post(route('ta.submissions.review', $submission), $data)->assertForbidden();
    }

    public function test_risk_api_success_and_outage_never_fabricate_a_result(): void
    {
        Http::fakeSequence()->push(['state' => 'available', 'probability' => .7, 'factors' => ['Overdue tasks'], 'model_version' => 'test-only'])->push([], 503);
        $service = app(RiskService::class);
        $this->assertSame('insufficient_data', $service->estimate($this->team, $this->milestone)->state);
        Http::assertNothingSent();
        Task::create(['team_id' => $this->team->id, 'title' => 'Build report', 'due_at' => now()->subDay()]);
        $this->assertSame('high', $service->estimate($this->team, $this->milestone)->level);
        $estimate = $service->estimate($this->team, $this->milestone);
        $this->assertSame('unavailable', $estimate->state);
        $this->assertNull($estimate->probability);
        $this->actingAs($this->other)->post(route('professor.risk-radar.refresh', $this->project))->assertForbidden();
    }

    public function test_invalid_files_do_not_create_any_submission_version(): void
    {
        $this->actingAs($this->student)->post(route('student.milestone-submissions.store'), [
            'team_id' => $this->team->id, 'milestone_id' => $this->milestone->id,
            'files' => [UploadedFile::fake()->createWithContent('script.php', '<?php echo 1;')],
        ])->assertSessionHasErrors('files.0');
        $this->assertDatabaseCount('submission_versions', 0);
    }

    public function test_binary_files_larger_than_the_old_mysql_packet_limit_round_trip(): void
    {
        $content = str_repeat('Verified report data. ', 60000);
        $this->actingAs($this->student)->post(route('student.milestone-submissions.store'), [
            'team_id' => $this->team->id, 'milestone_id' => $this->milestone->id,
            'files' => [UploadedFile::fake()->createWithContent('large-report.txt', $content)],
        ])->assertSessionHasNoErrors();
        $file = Attachment::firstOrFail();
        $this->assertSame(hash('sha256', $content), hash('sha256', $file->content));
        $this->assertGreaterThan(1048576, $file->size);
    }

    public function test_a_file_near_the_25_megabyte_limit_round_trips_without_truncation(): void
    {
        $content = str_repeat('x', 24 * 1024 * 1024);
        $this->actingAs($this->student)->post(route('student.milestone-submissions.store'), [
            'team_id' => $this->team->id,
            'milestone_id' => $this->milestone->id,
            'files' => [UploadedFile::fake()->createWithContent('near-limit.txt', $content)],
        ])->assertSessionHasNoErrors();

        $file = Attachment::firstOrFail();
        $this->assertSame(24 * 1024 * 1024, $file->size);
        $this->assertSame(hash('sha256', $content), hash('sha256', $file->content));
    }

    public function test_a_storage_failure_rolls_back_the_new_version_and_keeps_previous_work(): void
    {
        $submission = $this->upload();
        Attachment::creating(fn () => throw new \RuntimeException('Simulated storage outage'));
        try {
            app(SubmissionService::class)->submit($this->student, [
                'team_id' => $this->team->id, 'milestone_id' => $this->milestone->id,
                'files' => [UploadedFile::fake()->createWithContent('retry.txt', 'New version')],
            ]);
            $this->fail('The injected failure must be raised.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Simulated storage outage', $error->getMessage());
        } finally {
            Attachment::flushEventListeners();
        }
        $this->assertSame(1, $submission->versions()->count());
        $this->assertDatabaseCount('attachments', 1);
        $this->assertSame(1, $submission->fresh()->revision);
    }

    public function test_reminders_are_idempotent_and_follow_the_extended_deadline(): void
    {
        $this->project->update(['settings' => ['reminders' => true]]);
        $this->milestone->update(['due_at' => now()->addDays(3)]);
        $this->artisan('academic:remind')->assertSuccessful();
        $this->artisan('academic:remind')->assertSuccessful();
        $this->assertDatabaseCount('deadline_reminders', 1);
        $this->extend(['due_at' => now()->addDays(8)->toDateTimeString()])->assertSessionHasNoErrors();
        $this->artisan('academic:remind')->assertSuccessful();
        $this->assertDatabaseCount('deadline_reminders', 1);
    }

    public function test_effective_extended_deadlines_are_available_to_calendar_and_risk(): void
    {
        $this->milestone->update(['due_at' => now()->subDay()]);
        $this->extend()->assertSessionHasNoErrors();
        $this->assertSame($this->milestone->id, app(RiskService::class)->next($this->team)->id);
        $this->actingAs($this->professor)->get(route('professor.calendar.data'))->assertOk()->assertJsonPath('0.extended', true);
        $this->actingAs($this->other)->get(route('professor.calendar.data'))->assertExactJson([]);
    }

    public function test_exports_and_notification_read_actions_are_scoped(): void
    {
        $this->upload();
        $this->actingAs($this->professor)->get(route('professor.reports.export', 'submissions'))->assertOk();
        $response = $this->actingAs($this->other)->get(route('professor.reports.export', 'submissions'));
        $this->assertStringNotContainsString('Test project', $response->streamedContent());
        $this->get(route('academic.updates'))->assertOk()->assertSee('No updates yet.');
        $this->post(route('academic.updates.read', 'not-yours'))->assertNotFound();
    }

    public function test_malformed_array_inputs_return_validation_errors_instead_of_server_errors(): void
    {
        $this->actingAs($this->student)->post(route('student.milestone-submissions.store'), [
            'team_id' => $this->team->id, 'milestone_id' => $this->milestone->id, 'links' => 'bad-input',
        ])->assertSessionHasErrors('links');
        $submission = $this->upload();
        $this->actingAs($this->professor)->post(route('professor.submissions.review', $submission),
            $this->review($submission, ['scores' => 'bad-input', 'adjustments' => 'bad-input']))
            ->assertSessionHasErrors(['scores', 'adjustments']);
    }

    public function test_deactivated_accounts_lose_access_even_with_an_existing_session(): void
    {
        $this->professor->update(['status' => 'inactive']);
        $this->actingAs($this->professor)->get(route('professor.submissions.index'))->assertForbidden();
        $this->student->update(['status' => 'inactive']);
        $this->actingAs($this->student)->get(route('student.milestone-submissions.index'))->assertForbidden();
    }
}
