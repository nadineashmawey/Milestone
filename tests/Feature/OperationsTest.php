<?php

namespace Tests\Feature;

use App\Models\DataRequest;
use App\Models\ProblemReport;
use App\Models\Project;
use App\Models\SupportSession;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use App\Services\DatabaseBackup;
use App\Services\SystemHealth;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Admin tools, backups, two-factor sign-in, corrections, access requests and error pages (FR-91, FR-95, NFR-11, 21, 43, 47). */
class OperationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@demo.milestone.test')->firstOrFail();
        $this->student = User::where('email', 'student@demo.milestone.test')->firstOrFail();
    }

    public function test_admin_and_ta_pages_need_a_real_sign_in(): void
    {
        foreach (['admin.dashboard', 'admin.users', 'admin.system', 'ta.dashboard'] as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
        $this->actingAs($this->student)->get(route('admin.system'))->assertForbidden();
    }

    public function test_the_system_page_shows_health_and_handles_problem_reports(): void
    {
        $report = ProblemReport::create(['name' => 'Aya', 'email' => 'aya@miuegypt.edu.eg', 'category' => 'other', 'description' => 'The page stays blank.', 'reference' => 'MS-1234']);
        $this->actingAs($this->admin)->get(route('admin.system'))->assertOk()->assertSee('MS-1234')->assertSee('Database backup')->assertSee('Scheduled jobs');
        $this->patch(route('admin.system.reports.update', $report), ['status' => 'resolved'])->assertSessionHasNoErrors();
        $this->assertSame('resolved', $report->fresh()->status);
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_recent_errors_never_show_the_values_of_a_failed_query(): void
    {
        $file = storage_path('logs/laravel-9999-01-01.log');
        File::put($file, "[9999-01-01 10:00:00] local.ERROR: SQLSTATE[23000]: duplicate (Connection: mysql, SQL: insert into users values (secret@x.test)) {\"exception\":\"x\"}\n");
        try {
            $found = app(SystemHealth::class)->errors()[0];
        } finally {
            File::delete($file);
        }
        $this->assertSame('SQLSTATE[23000]: duplicate', $found['message']);
    }

    public function test_backups_keep_seven_days_and_four_weeks(): void
    {
        config(['backup.path' => $folder = storage_path('framework/testing/backups-'.uniqid())]);
        File::ensureDirectoryExists($folder);
        for ($day = 0; $day < 60; $day++) {
            File::put($folder.'/milestone-'.now()->subDays($day)->format('Y-m-d').'-020000.sql', 'x');
        }
        File::put($folder.'/notes.txt', 'keep me');
        try {
            $backups = app(DatabaseBackup::class);
            $backups->prune();
            $kept = collect($backups->all())->map(fn ($backup) => $backup['at']->format('Y-m-d'));
            for ($day = 0; $day < 7; $day++) {
                $this->assertContains(now()->subDays($day)->format('Y-m-d'), $kept);
            }
            $this->assertCount(4, $kept->map(fn ($date) => \Carbon\CarbonImmutable::parse($date)->format('o-W'))->unique());
            $this->assertLessThanOrEqual(11, $kept->count());
            $this->assertFileExists($folder.'/notes.txt');
        } finally {
            File::deleteDirectory($folder);
        }
    }

    public function test_an_admin_with_two_factor_needs_the_code_after_the_password(): void
    {
        $this->actingAs($this->admin)->post(route('admin.security.begin'), ['password' => 'demo1234'])->assertSessionHasNoErrors();
        $secret = $this->admin->fresh()->two_factor_secret;
        $this->post(route('admin.security.confirm'), ['code' => app(TwoFactor::class)->code($secret, intdiv(now()->timestamp, 30))])->assertSessionHasNoErrors();
        $this->assertNotNull($this->admin->fresh()->two_factor_confirmed_at);
        $this->assertStringNotContainsString($secret, (string) \DB::table('users')->where('id', $this->admin->id)->value('two_factor_secret'));
        $this->post(route('logout'));

        $this->post(route('login.submit'), ['email' => $this->admin->email, 'password' => 'demo1234'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->post(route('two-factor.answer'), ['code' => '000000'])->assertSessionHasErrors();
        $this->assertGuest();
        $this->travel(1)->minutes();
        $this->post(route('two-factor.answer'), ['code' => app(TwoFactor::class)->code($secret, intdiv(now()->timestamp, 30))])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->admin->fresh());
    }

    public function test_a_correction_is_asked_for_decided_and_announced(): void
    {
        Notification::fake();
        $this->actingAs($this->student)->get(route('profile.edit'))->assertOk()->assertSee('Your stored data')->assertSee('Work you submitted');
        $this->post(route('profile.corrections.store'), ['field' => 'name', 'requested_value' => 'Aya Hassan Ali'])->assertSessionHasNoErrors();
        $this->post(route('profile.corrections.store'), ['field' => 'name', 'requested_value' => 'Another'])->assertSessionHasErrorsIn('correction', 'field');
        $request = DataRequest::firstOrFail();

        $this->patchJson(route('admin.api.data-requests.decide', $request), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($this->admin)->patchJson(route('admin.api.data-requests.decide', $request), ['decision' => 'approved'])->assertOk();
        $this->assertSame('Aya Hassan Ali', $this->student->fresh()->name);
        Notification::assertSentTo($this->student, AcademicUpdate::class);
        $this->patchJson(route('admin.api.data-requests.decide', $request), ['decision' => 'rejected'])->assertUnprocessable();
    }

    public function test_a_support_session_is_logged_read_only_and_ends(): void
    {
        $project = Project::where('title', 'Software Engineering Capstone')->firstOrFail();
        $reason = SupportSession::REASONS[0];
        $url = $this->actingAs($this->admin)->postJson(route('admin.api.support.store', $project), ['reason' => $reason, 'details' => 'Student cannot open the team page.'])->assertCreated()->json('url');
        $this->get($url)->assertOk()->assertSee('This visit is logged');
        $this->assertDatabaseHas('audit_logs', ['action' => 'project.support_opened', 'subject_id' => $project->id]);
        $this->travel(SupportSession::MINUTES + 1)->minutes();
        $this->get($url)->assertRedirect(route('admin.projects'));
    }

    public function test_asking_for_access_tells_the_owner_and_gives_the_same_answer_either_way(): void
    {
        Notification::fake();
        $outsider = User::factory()->create(['role' => 'Student', 'status' => 'active']);
        $project = Project::where('title', 'Software Engineering Capstone')->firstOrFail();

        $missing = $this->actingAs($outsider)->get('/student/projects/99999')->assertNotFound()->getContent();
        $private = $this->get('/student/projects/'.$project->id)->assertNotFound()->getContent();
        $this->assertStringNotContainsString($project->title, $private);
        $clean = fn (string $html) => preg_replace(['/value="[^"]*"/', '/content="[^"]*"/'], '', $html);
        $this->assertSame($clean($missing), $clean($private));

        foreach (['student/projects/99999', 'student/projects/'.$project->id, 'student/projects/'.$project->id] as $path) {
            $this->post(route('access-requests.store'), ['path' => $path])->assertRedirect()->assertSessionHas('access_requested');
        }
        Notification::assertSentToTimes($project->professor, AcademicUpdate::class, 1);
    }

    public function test_pages_send_security_headers_and_errors_are_friendly(): void
    {
        $this->get('/')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/nothing-here')->assertNotFound()->assertSee('We can’t open this page', false)->assertDontSee('Request access');
    }

    public function test_every_role_gets_the_tour_once(): void
    {
        foreach (['professor' => 'professor.dashboard', 'ta' => 'ta.dashboard', 'admin' => 'admin.dashboard'] as $role => $route) {
            $user = User::where('email', $role.'@demo.milestone.test')->firstOrFail();
            $this->actingAs($user)->get(route($route))->assertOk()->assertSee('data-as-tour', false);
            $this->post(route('tour.seen'))->assertRedirect(route($route));
            $this->actingAs($user->fresh())->get(route($route))->assertDontSee('data-as-tour', false);
            $this->get(route($route, ['tour' => 1]))->assertSee('data-as-tour', false);
        }
    }
}
