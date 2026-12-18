<?php

namespace Tests\Feature;

use App\Jobs\RefreshGithubEvidence;
use App\Models\GithubRepository;
use App\Models\PersonalReminder;
use App\Models\Project;
use App\Models\Team;
use App\Models\TeamDeadline;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use App\Services\ClassReports;
use App\Support\PdfTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Reports, the calendar with personal reminders, and optional GitHub counts (FR-32, FR-73, FR-86, FR-100, FR-101). */
class ReportsAndCalendarTest extends TestCase
{
    use RefreshDatabase;

    private User $professor;

    private User $aya;

    private Project $project;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->professor = User::where('email', 'professor@demo.milestone.test')->firstOrFail();
        $this->aya = User::where('email', 'student@demo.milestone.test')->firstOrFail();
        $this->project = Project::where('title', 'Software Engineering Capstone')->firstOrFail();
        $this->team = $this->project->teams()->whereHas('members', fn ($q) => $q->where('users.id', $this->aya->id))->firstOrFail();
    }

    public function test_every_report_opens_and_downloads_as_csv_and_pdf(): void
    {
        foreach (array_keys(ClassReports::REPORTS) as $report) {
            $this->actingAs($this->professor)->get(route('professor.reports.index', ['report' => $report]))->assertOk()->assertSee('Download PDF');
            $this->get(route('professor.reports.export', $report))->assertOk()->assertDownload($report.'.csv');
            $this->assertStringStartsWith('%PDF-1.4', $this->get(route('professor.reports.pdf', $report))->assertOk()->getContent());
        }
        $this->get(route('professor.reports.index', ['report' => 'build']))->assertNotFound();
        $this->get(route('professor.reports.export', 'build'))->assertNotFound();
    }

    public function test_reports_follow_the_filters_and_never_show_another_professors_teams(): void
    {
        $rows = app(ClassReports::class)->build($this->professor, 'contributions', ['team' => $this->team->id])['rows'];
        $this->assertSame([$this->team->name], $rows->pluck(1)->unique()->values()->all());
        $this->assertContains($this->aya->name, $rows->pluck(2));

        $other = User::factory()->create(['role' => 'Professor', 'status' => 'active']);
        foreach (array_keys(ClassReports::REPORTS) as $report) {
            $this->assertCount(0, app(ClassReports::class)->build($other, $report, ['project' => $this->project->id, 'team' => $this->team->id])['rows'], $report);
        }
        $this->actingAs($this->aya)->get(route('professor.reports.index'))->assertForbidden();
    }

    public function test_the_pdf_wraps_long_text_and_numbers_its_pages(): void
    {
        $pdf = PdfTable::make('Grades (all)', 'Professor', ['Name', 'Note'], array_fill(0, 120, ['Zoë (A)', str_repeat('long words here ', 20)]));
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $streams);
        $pages = array_map(gzuncompress(...), $streams[1]);
        $this->assertGreaterThan(3, count($pages));
        $this->assertStringContainsString('Page 1 of '.count($pages), $pages[0]);
        $this->assertStringContainsString("Zo\xEB \\(A\\)", $pages[0]);
        // The offset table points at the real objects.
        preg_match('/startxref\n(\d+)/', $pdf, $start);
        $this->assertSame('xref', substr($pdf, (int) $start[1], 4));
        preg_match_all('/^(\d{10}) 00000 n/m', $pdf, $offsets);
        foreach ($offsets[1] as $index => $offset) {
            $this->assertStringStartsWith(($index + 1).' 0 obj', substr($pdf, (int) $offset, 12));
        }
    }

    public function test_the_calendar_shows_the_teams_extended_date_and_own_tasks(): void
    {
        $milestone = $this->project->milestones()->orderByDesc('due_at')->firstOrFail();
        $month = $milestone->due_at->format('Y-m');
        $this->actingAs($this->aya)->get(route('student.calendar.index', ['month' => $month]))->assertOk()->assertSee($milestone->name)->assertDontSee('Extended from');

        TeamDeadline::updateOrCreate(['team_id' => $this->team->id, 'milestone_id' => $milestone->id], ['due_at' => $milestone->due_at->copy()->addHours(5)]);
        $this->get(route('student.calendar.index', ['month' => $month]))->assertSee('Extended from');
        $this->actingAs($this->professor)->get(route('professor.calendar.index', ['month' => $month]))->assertOk()->assertSee($milestone->name.' · '.$this->team->name);
        $this->actingAs(User::where('email', 'ta@demo.milestone.test')->firstOrFail())->get(route('ta.calendar.index', ['month' => 'nonsense']))->assertOk();
    }

    public function test_a_personal_reminder_is_private_and_sent_once(): void
    {
        Notification::fake();
        $this->actingAs($this->aya)->post(route('calendar.reminders.store'), ['title' => 'Book the lab', 'remind_at' => now()->subHour()->format('Y-m-d\TH:i')])->assertSessionHasErrors('remind_at');
        $this->post(route('calendar.reminders.store'), ['title' => 'Book the lab', 'remind_at' => now()->addHour()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $reminder = PersonalReminder::firstOrFail();
        $month = $reminder->remind_at->format('Y-m');
        $this->get(route('student.calendar.index', ['month' => $month]))->assertSee('Book the lab');
        $this->actingAs($this->professor)->get(route('professor.calendar.index', ['month' => $month]))->assertDontSee('Book the lab');
        $this->delete(route('calendar.reminders.destroy', $reminder))->assertNotFound();

        $this->artisan('calendar:remind');
        Notification::assertNothingSent();
        $this->travel(2)->hours();
        $this->artisan('calendar:remind');
        $this->artisan('calendar:remind');
        Notification::assertSentToTimes($this->aya, AcademicUpdate::class, 1);
    }

    public function test_github_commits_are_counted_only_for_members_who_opted_in(): void
    {
        Queue::fake();
        $this->actingAs($this->aya)->post(route('work.github.connect', $this->team), ['repository' => 'not a repo'])->assertSessionHasErrorsIn('github', 'repository');
        $this->post(route('work.github.connect', $this->team), ['repository' => 'https://github.com/team-one/capstone.git'])->assertSessionHasNoErrors();
        $repository = GithubRepository::firstOrFail();
        $this->assertSame('team-one/capstone', $repository->name);
        $this->post(route('work.github.share', $this->team), ['username' => 'aya-h'])->assertSessionHasNoErrors();

        Http::fake(['api.github.com/*' => Http::response([['sha' => 'b', 'commit' => ['message' => 'Second', 'author' => ['date' => '2026-10-01T10:00:00Z']]], ['sha' => 'a', 'commit' => ['message' => 'First', 'author' => ['date' => '2026-09-30T10:00:00Z']]]])]);
        (new RefreshGithubEvidence($repository->id))->handle();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'author=aya-h') && $request->method() === 'GET');
        $this->assertSame(2, $repository->contributors()->first()->commits);
        $this->get(route('student.projects.show', $this->project))->assertOk()->assertSee('2 commits');
        $rows = app(ClassReports::class)->build($this->professor, 'contributions', ['team' => $this->team->id])['rows'];
        $this->assertSame('2', $rows->firstWhere(2, $this->aya->name)[9]);
        $this->assertSame('Not shared', $rows->first(fn ($row) => $row[2] !== $this->aya->name)[9]);
        $this->delete(route('work.github.unshare', $this->team));
        $this->assertSame(0, $repository->contributors()->count());
    }

    public function test_a_github_failure_keeps_the_old_numbers_and_says_so(): void
    {
        $repository = GithubRepository::create(['team_id' => $this->team->id, 'name' => 'team-one/capstone', 'synced_at' => now()]);
        $repository->contributors()->create(['user_id' => $this->aya->id, 'username' => 'aya-h', 'commits' => 7]);
        Http::fake(['*' => Http::response('', 503)]);
        try {
            (new RefreshGithubEvidence($repository->id))->handle();
            $this->fail('The job should fail so the queue retries it.');
        } catch (\RuntimeException) {
        }
        $this->assertTrue($repository->fresh()->isStale());
        $this->actingAs($this->aya)->get(route('student.projects.show', $this->project))->assertOk()->assertSee('7 commits')->assertSee('These numbers may be old');
        $mate = $this->team->members()->where('users.id', '!=', $this->aya->id)->firstOrFail();
        $this->actingAs($mate)->delete(route('work.github.disconnect', $this->team))->assertForbidden();
    }
}
