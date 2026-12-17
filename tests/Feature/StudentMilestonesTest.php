<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionDraft;
use App\Models\SubmissionDraftFile;
use App\Models\User;
use App\Support\ZinaDemoData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class StudentMilestonesTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = '/student/projects/software-engineering-capstone/milestones';

    private const DRAFT = self::PAGE.'/m2/draft';

    private const SUBMIT = self::PAGE.'/m2/submit';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function as(string $email): static
    {
        return $this->actingAs(User::where('email', $email)->firstOrFail());
    }

    private function asLeader(): static
    {
        return $this->as('student@demo.milestone.test');
    }

    private function asMember(): static
    {
        return $this->as('malek.mansour@university.edu');
    }

    private function capstone(): Project
    {
        return Project::where('title', 'Software Engineering Capstone')->firstOrFail();
    }

    private function m2Submission(): Submission
    {
        $team = $this->capstone()->teams()->where('name', 'Team 1')->firstOrFail();

        return Submission::where('team_id', $team->id)->where('milestone_id', $this->capstone()->milestones[1]->id)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function validDraft(array $overrides = []): array
    {
        return [
            'document' => UploadedFile::fake()->createWithContent('design-v2.pdf', '%PDF-1.7 design document, version 2'),
            'presentation' => UploadedFile::fake()->createWithContent('design-v2.pptx', 'slides for version 2'),
            'checklist' => ['final' => '1', 'access' => '1', 'approved' => '1'],
            ...$overrides,
        ];
    }

    public function test_it_shows_the_timeline_from_the_database(): void
    {
        $this->asLeader()->get(self::PAGE)
            ->assertOk()
            ->assertSeeInOrder(['M1 · Proposal', 'M2 · Design Document', 'M3 · Final Demo'])
            ->assertSee('Graded · locked')
            ->assertSee('<strong>8.2</strong> / 10', false)
            ->assertSee('Research and rationale')
            ->assertSee('Released by Professor Lee on Oct 2')
            ->assertSee('Opens after Professor Lee grades M2.')
            ->assertSee('Academic');
    }

    public function test_the_project_opens_by_id_as_well_as_by_its_old_address(): void
    {
        $this->asLeader()->get('/student/projects/'.$this->capstone()->id.'/milestones')->assertOk()->assertSee('M2 · Design Document');
    }

    public function test_the_active_milestone_shows_its_deadline_status_history_and_feedback(): void
    {
        $this->asLeader()->get(self::PAGE)
            ->assertOk()
            ->assertSee('Sun, Oct 18 · 5:00 PM')
            ->assertSee('days left')
            ->assertSeeInOrder(ZinaDemoData::SUBMISSION_STATUSES)
            ->assertSee('Needs resubmission')
            ->assertSeeInOrder(['Submitted', 'Oct 9, 3:40 PM', 'TA reviewed', 'Oct 10, 11:05 AM', 'Needs resubmission', 'Oct 11, 2:30 PM'])
            ->assertSee('Sara Ahmed')
            ->assertSee('Teaching assistant')
            ->assertSee('Add cardinality labels to the ERD');
    }

    public function test_the_leader_gets_an_upload_field_for_each_deliverable(): void
    {
        $this->asLeader()->get(self::PAGE)
            ->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="document"', false)
            ->assertSee('name="presentation"', false)
            ->assertSee('Review submission')
            ->assertDontSee('Only your team leader');
    }

    public function test_a_team_member_sees_the_requirements_but_cannot_submit(): void
    {
        $this->asMember()->get(self::PAGE)
            ->assertOk()
            ->assertSee('Only your team leader, Aya Hassan, can submit.')
            ->assertSee('Presentation')
            ->assertDontSee('enctype="multipart/form-data"', false);
    }

    public function test_the_server_refuses_a_submission_from_a_team_member(): void
    {
        $this->asMember()->post(self::DRAFT, $this->validDraft())->assertForbidden();
        $this->asMember()->post(self::SUBMIT)->assertForbidden();
    }

    public function test_locked_milestones_and_independent_projects_refuse_submissions(): void
    {
        $this->asLeader()->post(self::PAGE.'/m3/draft', $this->validDraft())->assertForbidden();
        $this->asLeader()->post('/student/projects/campus-navigation-app/milestones/m2/draft', $this->validDraft())->assertForbidden();
        $this->asLeader()->post('/student/projects/no-such-project/milestones/m2/draft', $this->validDraft())->assertNotFound();
    }

    public function test_students_outside_the_team_cannot_see_or_submit_its_work(): void
    {
        // Dina is in the course but on no team yet; Salma isn't in the course at all.
        $this->as('dina.nasser@university.edu')->get(self::PAGE)->assertOk()->assertSee('You’re not on a course team yet.')->assertDontSee('team1-design-v1.pdf');
        $this->as('dina.nasser@university.edu')->post(self::DRAFT, $this->validDraft())->assertForbidden();
        $this->as('salma.nabil@university.edu')->get(self::PAGE)->assertNotFound();
        $this->as('salma.nabil@university.edu')->post(self::DRAFT, $this->validDraft())->assertNotFound();
    }

    public function test_independent_projects_explain_there_are_no_submissions(): void
    {
        $this->asLeader()->get('/student/projects/campus-navigation-app/milestones')
            ->assertOk()
            ->assertSee('Independent projects don’t have milestone submissions.')
            ->assertSee('Go to your course milestones');
    }

    public function test_every_deliverable_and_checklist_item_is_required(): void
    {
        $this->asLeader()->from(self::PAGE)
            ->post(self::DRAFT, [])
            ->assertRedirect(self::PAGE)
            ->assertSessionHasErrors(['document' => 'Attach the document.', 'presentation', 'checklist']);

        $this->from(self::PAGE)
            ->post(self::DRAFT, $this->validDraft(['checklist' => ['final' => '1']]))
            ->assertSessionHasErrors(['checklist.access', 'checklist.approved']);
    }

    public function test_files_over_25_mb_are_rejected(): void
    {
        $this->asLeader()->from(self::PAGE)
            ->post(self::DRAFT, $this->validDraft(['document' => UploadedFile::fake()->create('huge.pdf', 26 * 1024)]))
            ->assertSessionHasErrors(['document' => 'Each file can be up to 25 MB. Compress it or split it into a ZIP.']);
    }

    public function test_unsupported_and_macro_enabled_files_are_rejected(): void
    {
        $this->asLeader()->from(self::PAGE)
            ->post(self::DRAFT, $this->validDraft([
                'document' => UploadedFile::fake()->create('report.docm', 10),
                'presentation' => UploadedFile::fake()->create('virus.exe', 10),
            ]))
            ->assertSessionHasErrors(['document', 'presentation']);
    }

    public function test_milestones_that_ask_for_a_github_link_check_it(): void
    {
        $this->capstone()->milestones[1]->update(['deliverable_types' => ['file', 'github']]);

        $this->asLeader()->from(self::PAGE)
            ->post(self::DRAFT, [...$this->validDraft(), 'repository' => 'https://gitlab.com/team-1/capstone'])
            ->assertSessionHasErrors(['repository' => 'Link to a GitHub repository, like https://github.com/team-1/capstone.']);

        $this->post(self::DRAFT, [...$this->validDraft(), 'repository' => 'https://github.com/team-1/capstone'])->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertSee('GitHub repository')->assertSee('https://github.com/team-1/capstone');
    }

    public function test_a_valid_draft_is_stored_and_goes_to_the_confirm_step(): void
    {
        $this->asLeader()->post(self::DRAFT, $this->validDraft())->assertRedirect(self::PAGE.'#confirm');

        $draft = SubmissionDraft::with('files')->sole();
        $this->assertSame(1, $this->m2Submission()->versions()->count());
        $this->assertSame(['design-v2.pdf', 'design-v2.pptx'], $draft->files->pluck('name')->all());
        $this->assertSame('%PDF-1.7 design document, version 2', SubmissionDraftFile::where('name', 'design-v2.pdf')->value('content'));

        $this->get(self::PAGE)
            ->assertOk()
            ->assertSee('Review version 2 before you submit')
            ->assertSee('design-v2.pdf')
            ->assertSee('Submit version 2 to Professor Lee');
    }

    public function test_a_new_draft_replaces_the_old_one_and_can_be_discarded(): void
    {
        $this->asLeader()->post(self::DRAFT, $this->validDraft());
        $this->post(self::DRAFT, $this->validDraft(['document' => UploadedFile::fake()->createWithContent('design-v2b.pdf', 'again')]));
        $this->assertSame(1, SubmissionDraft::count());

        $this->post(self::PAGE.'/m2/draft/discard')->assertRedirect(self::PAGE.'#submit');
        $this->assertSame(0, SubmissionDraft::count());
        $this->assertSame(0, SubmissionDraftFile::where('name', 'like', 'design-v2%')->count());
    }

    public function test_a_failed_upload_keeps_the_draft_and_offers_a_retry(): void
    {
        $this->asLeader()->post(self::DRAFT, $this->validDraft());

        $this->post(self::SUBMIT, ['simulate_failure' => '1'])->assertRedirect(self::PAGE.'#confirm');

        $this->get(self::PAGE)
            ->assertSee('We couldn’t store version 2.')
            ->assertSee('Retry submission')
            ->assertSee('design-v2.pdf')
            ->assertDontSee('Version 2 received');
        $this->assertSame(1, $this->m2Submission()->versions()->count());
    }

    public function test_a_stored_file_that_does_not_match_its_upload_is_never_reported_as_received(): void
    {
        $this->asLeader()->post(self::DRAFT, $this->validDraft());
        SubmissionDraftFile::where('name', 'design-v2.pdf')->update(['content' => 'corrupted']);

        $this->post(self::SUBMIT)->assertRedirect(self::PAGE.'#confirm')->assertSessionHas('submission_failed');
        $this->assertSame(1, $this->m2Submission()->versions()->count());
    }

    public function test_confirming_stores_a_new_version_and_shows_a_receipt(): void
    {
        $this->asLeader()->post(self::DRAFT, $this->validDraft());

        $this->post(self::SUBMIT)->assertRedirect(self::PAGE.'#receipt');

        $submission = $this->m2Submission();
        $this->assertSame('Submitted', $submission->status);
        $this->assertSame([2, 1], $submission->versions()->latest('number')->pluck('number')->all());
        $this->assertSame(0, SubmissionDraft::count());
        $this->assertSame(['design-v2.pdf', 'design-v2.pptx'], $submission->versions()->latest('number')->first()->attachments()->orderBy('id')->pluck('name')->all());
        $this->assertTrue(AuditLog::where('action', 'submission.submitted')->exists());

        $this->get(self::PAGE)
            ->assertOk()
            ->assertSee('Version 2 received')
            ->assertSee('Submitted by Aya Hassan')
            ->assertSee('2 versions, all kept');

        // The professor sees it straight away.
        $this->as('professor@demo.milestone.test')->get('/professor/dashboard')
            ->assertSee('Team 1 resubmitted M2 Design Document')
            ->assertSee('submitted M2 Design Document, version 2');
    }

    public function test_submitting_without_a_draft_is_handled(): void
    {
        $this->asLeader()->post(self::SUBMIT)->assertRedirect(self::PAGE.'#submit');
        $this->get(self::PAGE)->assertSee('There was nothing to submit.');
    }

    public function test_a_submitted_version_cant_change_after_the_deadline(): void
    {
        $this->capstone()->milestones[1]->update(['due_at' => '2026-10-12 17:00:00']);

        $this->asLeader()->get(self::PAGE)
            ->assertSee('The deadline for M2 has passed, so your submitted version can’t be changed.')
            ->assertSee('day overdue')
            ->assertDontSee('enctype="multipart/form-data"', false);
        $this->post(self::DRAFT, $this->validDraft())->assertForbidden();
    }

    public function test_team_members_can_download_submitted_files_and_nobody_else_can(): void
    {
        $file = \App\Models\Attachment::where('name', 'team1-design-v1.pdf')->firstOrFail();
        $url = self::PAGE.'/m2/files/'.$file->id;

        $this->asMember()->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('team1-design-v1.pdf');

        $this->as('laila.fawzy@university.edu')->get($url)->assertNotFound();
        $this->asLeader()->get(self::PAGE)->assertSee('href="'.url('/student/projects/'.$this->capstone()->id.'/milestones/m2/files/'.$file->id).'"', false);
    }

    public function test_each_state_renders(): void
    {
        $this->asLeader()->get(self::PAGE.'?state=empty')->assertOk()->assertSee('No milestones yet.');
        $this->get(self::PAGE.'?state=loading')->assertOk()->assertSee('Loading milestones');
        $this->get(self::PAGE.'?state=error')->assertOk()->assertSee('We couldn’t load the milestones.')->assertSee('Try again');
    }

    public function test_unknown_projects_are_not_found(): void
    {
        $this->asLeader()->get('/student/projects/no-such-project/milestones')->assertNotFound();
        $this->get('/student/projects/999999/milestones')->assertNotFound();
    }

    public function test_with_nobody_signed_in_the_demo_student_stands_in(): void
    {
        $this->get(self::PAGE)->assertOk()->assertSee('Team leader view');
    }

    public function test_a_milestone_key_must_exist(): void
    {
        $this->asLeader()->post(self::PAGE.'/m9/draft', $this->validDraft())->assertNotFound();
        $this->assertInstanceOf(Milestone::class, $this->capstone()->milestones[2]);
    }

    private function extendM2(string $until, string $projectDeadline = '2026-10-12 17:00:00'): void
    {
        $milestone = $this->capstone()->milestones[1];
        $milestone->update(['due_at' => $projectDeadline]);
        \App\Models\TeamDeadline::create(['team_id' => $this->m2Submission()->team_id, 'milestone_id' => $milestone->id, 'due_at' => $until]);
    }

    public function test_a_team_extension_keeps_submissions_open_after_the_original_deadline(): void
    {
        $this->extendM2('2026-10-20 17:00:00');

        $this->asLeader()->get(self::PAGE)->assertSee('Tue, Oct 20 · 5:00 PM (extended from Oct 12)')->assertDontSee('can’t be changed');
        $this->post(self::DRAFT, $this->validDraft())->assertSessionHasNoErrors();
        $this->post(self::SUBMIT)->assertRedirect(self::PAGE.'#receipt');
        $this->get(self::PAGE)->assertSee('Version 2 received');

        $this->get('/student/dashboard')->assertSee('Tue, Oct 20 · 5:00 PM');
        $this->as('laila.fawzy@university.edu')->post(self::DRAFT, $this->validDraft())->assertForbidden();
    }

    public function test_a_submission_notifies_the_professor_the_ta_and_the_team(): void
    {
        $this->asLeader()->post(self::DRAFT, $this->validDraft());
        $this->post(self::SUBMIT);

        foreach (['professor@demo.milestone.test', 'ta@demo.milestone.test', 'malek.mansour@university.edu'] as $email) {
            $this->assertSame('Team 1 submitted M2 Design Document (version 2).', User::where('email', $email)->first()->notifications()->first()?->data['message']);
        }
        $this->assertSame(0, User::where('email', 'laila.fawzy@university.edu')->first()->notifications()->count());
    }

    public function test_a_review_on_the_professors_page_shows_here(): void
    {
        $submission = $this->m2Submission();
        $review = $submission->reviews()->make(['submission_version_id' => $submission->versions()->value('id'), 'reviewer_id' => User::where('email', 'professor@demo.milestone.test')->value('id'), 'action' => 'draft', 'feedback' => 'Not sent yet', 'scores' => [], 'adjustments' => []]);
        $review->save();
        $this->asLeader()->get(self::PAGE)->assertDontSee('Not sent yet');

        $leader = $submission->team->leader_id;
        $submission->reviews()->create(['submission_version_id' => $submission->versions()->value('id'), 'reviewer_id' => $review->reviewer_id, 'action' => 'finalize', 'feedback' => 'Well done', 'grade' => 13,
            'scores' => [], 'adjustments' => [$leader => ['amount' => 1, 'reason' => 'Led the redesign.']]]);
        $submission->update(['status' => 'Graded', 'grade' => 13, 'finalized_at' => now()]);

        $this->asLeader()->get(self::PAGE)->assertSee('Well done')->assertSee('<strong>13</strong> / '.round(50 * $this->capstone()->milestones[1]->weight / 100, 1), false)->assertSee('Led the redesign.');
        $this->asMember()->get(self::PAGE)->assertSee('Well done')->assertDontSee('Led the redesign.');
    }

    public function test_a_team_that_missed_the_deadline_can_still_submit_once_marked_late(): void
    {
        $submission = $this->m2Submission();
        $versions = $submission->versions()->pluck('id');
        \Illuminate\Support\Facades\DB::table('attachments')->whereIn('submission_version_id', $versions)->delete();
        \Illuminate\Support\Facades\DB::table('submission_reviews')->where('submission_id', $submission->id)->delete();
        \Illuminate\Support\Facades\DB::table('submission_versions')->whereIn('id', $versions)->delete();
        \Illuminate\Support\Facades\DB::table('submissions')->where('id', $submission->id)->delete();
        $this->capstone()->milestones[1]->update(['due_at' => '2026-10-12 17:00:00']);

        $this->asLeader()->post(self::DRAFT, $this->validDraft())->assertSessionHasNoErrors();
        $this->get(self::PAGE)->assertSee('The deadline has passed.')->assertSee('It will be marked Late');
        $this->post(self::SUBMIT)->assertRedirect(self::PAGE.'#receipt');

        $this->get(self::PAGE)->assertSee('It’s marked Late, with no automatic penalty.');
        $this->assertSame(1, $this->m2Submission()->versions()->count());

        $this->post(self::DRAFT, $this->validDraft())->assertForbidden();
    }
}
