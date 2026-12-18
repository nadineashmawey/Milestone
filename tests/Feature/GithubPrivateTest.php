<?php

namespace Tests\Feature;

use App\Jobs\RefreshGithubEvidence;
use App\Models\GithubRepository;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Services\GithubApp;
use App\Support\EnvironmentFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Signing in on GitHub, private repositories and confirmed usernames (FR-101). GitHub is replaced by canned answers. */
class GithubPrivateTest extends TestCase
{
    use RefreshDatabase;

    /** Made for these tests only. */
    private static ?array $keys = null;

    private User $aya;

    private User $mate;

    private Team $team;

    private string $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Queue::fake();
        Http::preventStrayRequests();
        $this->aya = User::where('email', 'student@demo.milestone.test')->firstOrFail();
        $project = Project::where('title', 'Software Engineering Capstone')->firstOrFail();
        $this->team = $project->teams()->whereHas('members', fn ($q) => $q->where('users.id', $this->aya->id))->firstOrFail();
        $this->mate = $this->team->members()->where('users.id', '!=', $this->aya->id)->firstOrFail();
        $this->page = route('student.projects.show', $project->id).'#github';
        self::$keys ??= $this->makeKeys();
        config(['services.github' => ['token' => null, 'slug' => 'milestone-test', 'client_id' => 'Iv1.test', 'client_secret' => 'shh', 'private_key' => base64_encode(self::$keys[0])]]);
    }

    /** @return array{0: string, 1: string} */
    private function makeKeys(): array
    {
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $file = tempnam(sys_get_temp_dir(), 'ssl');
        file_put_contents($file, "[req]\ndistinguished_name = dn\n[dn]\n"); // Windows has no default openssl.cnf
        $key = openssl_pkey_new($options + ['config' => $file]);
        openssl_pkey_export($key, $private, null, ['config' => $file]);
        unlink($file);

        return [$private, openssl_pkey_get_details($key)['key']];
    }

    private function fakeGithub(array $more = []): void
    {
        Http::fake($more + [
            'github.com/login/oauth/access_token' => Http::response(['access_token' => 'ghu_person', 'token_type' => 'bearer']),
            'api.github.com/user' => Http::response(['login' => 'Aya-H']),
            'api.github.com/user/installations?*' => Http::response(['installations' => [['id' => 77, 'suspended_at' => null], ['id' => 78, 'suspended_at' => '2026-01-01T00:00:00Z']]]),
            'api.github.com/user/installations/77/repositories*' => Http::response(['repositories' => [
                ['full_name' => 'team-one/secret', 'private' => true, 'default_branch' => 'main'],
                ['full_name' => 'team-one/open', 'private' => false, 'default_branch' => 'main'],
            ]]),
            'api.github.com/applications/*' => Http::response(null, 204),
            'api.github.com/app/installations/77/access_tokens' => Http::response(['token' => 'ghs_hour'], 201),
            'api.github.com/repos/team-one/secret/commits*' => Http::response([['sha' => 'abc1234', 'parents' => [['sha' => 'x']], 'commit' => ['message' => 'Private work', 'author' => ['date' => '2026-10-01T10:00:00Z']]]]),
        ]);
    }

    /** Presses the button and returns what Milestone sent to GitHub. */
    private function start(User $user, string $purpose): array
    {
        $address = $this->actingAs($user)->post(route('work.github.signin', [$this->team, $purpose]))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://github.com/login/oauth/authorize?', $address);
        parse_str(parse_url($address, PHP_URL_QUERY), $query);

        return $query;
    }

    private function signIn(User $user, string $purpose): TestResponse
    {
        $query = $this->start($user, $purpose);

        return $this->get(route('github.callback', ['code' => 'one-time', 'state' => $query['state']]));
    }

    public function test_a_leader_connects_a_private_repository_and_its_commits_are_read(): void
    {
        $this->fakeGithub();
        $this->signIn($this->aya, 'connect')->assertRedirect(route('work.github.choose', $this->team));
        $this->get(route('work.github.choose', $this->team))->assertOk()->assertSee('team-one/secret')->assertSee('team-one/open')->assertSee('https://github.com/apps/milestone-test/installations/new');
        $this->post(route('work.github.pick', $this->team), ['repository' => 'team-one/secret', 'branch' => 'phase2'])->assertRedirect($this->page);
        $repository = GithubRepository::firstOrFail();
        $this->assertSame(['team-one/secret', 'phase2', 77, true], [$repository->name, $repository->branch, $repository->installation_id, $repository->private]);

        $this->signIn($this->aya, 'share')->assertRedirect($this->page);
        (new RefreshGithubEvidence($repository->id))->handle();
        $this->assertSame(1, $repository->contributors()->first()->commits);
        $this->get(route('teams.github', $this->team))->assertOk()->assertSee('Private work')->assertSee('confirmed on GitHub')->assertSee('This repository is private');

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/access_tokens') && $request['repositories'] === ['secret'] && $request['permissions'] === ['contents' => 'read', 'metadata' => 'read']);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/repos/team-one/secret/commits') && $request->hasHeader('Authorization', 'Bearer ghs_hour'));
    }

    public function test_the_sign_in_is_protected_and_the_persons_token_is_given_back_and_never_stored(): void
    {
        $this->fakeGithub();
        $query = $this->start($this->aya, 'connect');
        $this->assertSame(['Iv1.test', 'S256', route('github.callback')], [$query['client_id'], $query['code_challenge_method'], $query['redirect_uri']]);
        $this->get(route('github.callback', ['code' => 'one-time', 'state' => $query['state']]));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/login/oauth/access_token')
            && rtrim(strtr(base64_encode(hash('sha256', $request['code_verifier'], true)), '+/', '-_'), '=') === $query['code_challenge']);
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/applications/Iv1.test/token') && $request['access_token'] === 'ghu_person');
        $this->assertStringNotContainsString('ghu_person', json_encode(session()->all()));
    }

    public function test_milestone_proves_itself_to_github_with_a_short_signature(): void
    {
        $this->fakeGithub();
        $this->travelTo('2026-10-13 09:00'); // the demo clock must not reach GitHub
        $this->assertSame('ghs_hour', app(GithubApp::class)->repositoryToken(77, 'team-one/secret'));
        Http::assertSent(function (Request $request) {
            [$head, $body, $signature] = explode('.', substr($request->header('Authorization')[0], 7));
            $decode = fn ($part) => base64_decode(strtr($part, '-_', '+/'));
            $claims = json_decode($decode($body), true);

            return openssl_verify("$head.$body", $decode($signature), self::$keys[1], OPENSSL_ALGO_SHA256) === 1
                && $claims['iss'] === 'Iv1.test' && $claims['exp'] - $claims['iat'] <= 600 && abs($claims['iat'] + 60 - time()) < 30;
        });
    }

    public function test_a_sign_in_that_did_not_start_here_changes_nothing(): void
    {
        $this->fakeGithub();
        $projects = route('student.projects.index');
        $this->actingAs($this->aya)->get(route('github.callback', ['code' => 'x', 'state' => 'y']))->assertRedirect($projects);
        $query = $this->start($this->aya, 'connect');
        $this->get(route('github.callback', ['code' => 'x', 'state' => 'wrong']))->assertRedirect($projects);
        $this->get(route('github.callback', ['code' => 'x', 'state' => $query['state']]))->assertRedirect($projects); // used up
        $query = $this->start($this->aya, 'connect');
        $this->get(route('github.callback').'?code[]=x&state[]=y')->assertRedirect($projects);
        $query = $this->start($this->aya, 'connect');
        $this->actingAs($this->mate)->get(route('github.callback', ['code' => 'x', 'state' => $query['state']]))->assertRedirect($projects);
        $query = $this->start($this->aya, 'connect');
        $this->travel(16)->minutes();
        $this->get(route('github.callback', ['code' => 'x', 'state' => $query['state']]))->assertRedirect($projects);
        $this->followRedirects($this->get(route('github.callback')))->assertSee('too old');
        Http::assertNothingSent();
    }

    public function test_cancelling_on_github_and_github_failing_are_explained(): void
    {
        $query = $this->start($this->aya, 'connect');
        $this->followRedirects($this->get(route('github.callback', ['error' => 'access_denied', 'state' => $query['state']])))->assertSee('You didn’t finish signing in');
        $this->fakeGithub(['github.com/login/oauth/access_token' => Http::response(['error' => 'bad_verification_code'])]);
        $this->followRedirects($this->signIn($this->aya, 'connect'))->assertSee('GitHub couldn’t finish the sign-in');
        $this->assertSame(0, GithubRepository::count());
    }

    public function test_only_a_repository_from_githubs_list_can_be_picked_and_only_by_the_leader(): void
    {
        $this->fakeGithub();
        $this->actingAs($this->mate)->post(route('work.github.signin', [$this->team, 'connect']))->assertForbidden();
        $this->signIn($this->aya, 'connect');
        $this->post(route('work.github.pick', $this->team), ['repository' => 'someone/else'])->assertSessionHasErrors('repository');
        $this->post(route('work.github.pick', $this->team), ['repository' => ['x'], 'branch' => ['y']])->assertSessionHasErrors(['repository', 'branch']);
        $this->actingAs($this->mate)->get(route('work.github.choose', $this->team))->assertForbidden();
        $this->post(route('work.github.pick', $this->team), ['repository' => 'team-one/secret'])->assertForbidden();
        $this->actingAs($this->aya)->travel(16)->minutes();
        $this->get(route('work.github.choose', $this->team))->assertRedirect($this->page);
        $this->assertSame(0, GithubRepository::count());
    }

    public function test_no_access_yet_points_to_github_and_coming_back_offers_the_list(): void
    {
        $this->fakeGithub(['api.github.com/user/installations?*' => Http::response(['installations' => []])]);
        $this->signIn($this->aya, 'connect');
        $this->get(route('work.github.choose', $this->team))->assertOk()->assertSee('Give Milestone access on GitHub')->assertDontSee('Connect this repository');
        $this->get(route('github.installed', ['installation_id' => 999]))->assertOk()->assertSee('Choose the repository');
        $this->actingAs($this->mate)->get(route('github.installed'))->assertRedirect(route('student.projects.index'));
    }

    public function test_confirming_a_username_beats_a_teammate_who_only_typed_it(): void
    {
        $this->fakeGithub();
        $repository = GithubRepository::create(['team_id' => $this->team->id, 'name' => 'team-one/open']);
        $this->actingAs($this->mate)->post(route('work.github.share', $this->team), ['username' => 'aya-h'])->assertSessionHasNoErrors();
        $this->signIn($this->aya, 'share');
        $this->assertSame([[$this->aya->id, 'Aya-H']], $repository->contributors()->get()->map(fn ($p) => [$p->user_id, $p->username])->all());
        $this->assertNotNull($repository->contributors()->first()->confirmed_at);
        $this->followRedirects($this->signIn($this->mate, 'share'))->assertSee('already confirmed');
        $this->assertSame(1, $repository->contributors()->count());
        // Typing a name again is no longer confirmed.
        $this->actingAs($this->aya)->post(route('work.github.share', $this->team), ['username' => 'other']);
        $this->assertNull($repository->contributors()->first()->confirmed_at);
    }

    public function test_losing_access_is_explained_and_keeps_the_earlier_commits(): void
    {
        $this->fakeGithub(['api.github.com/app/installations/77/access_tokens' => Http::response(['message' => 'Not Found'], 404)]);
        $repository = GithubRepository::create(['team_id' => $this->team->id, 'name' => 'team-one/secret', 'installation_id' => 77, 'private' => true]);
        $repository->contributors()->create(['user_id' => $this->aya->id, 'username' => 'aya-h', 'commits' => 5]);
        (new RefreshGithubEvidence($repository->id))->handle();
        $this->assertStringContainsString('no longer lets Milestone read', $repository->refresh()->failure);
        $this->assertSame(5, $repository->contributors()->first()->commits);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/repos/'));
    }

    public function test_changing_only_the_branch_keeps_private_access(): void
    {
        $repository = GithubRepository::create(['team_id' => $this->team->id, 'name' => 'team-one/secret', 'installation_id' => 77, 'private' => true]);
        $this->actingAs($this->aya)->post(route('work.github.connect', $this->team), ['repository' => 'team-one/secret', 'branch' => 'phase2'])->assertSessionHasNoErrors();
        $this->assertSame([77, true, 'phase2'], [$repository->refresh()->installation_id, $repository->private, $repository->branch]);
        $this->post(route('work.github.connect', $this->team), ['repository' => 'team-one/open']);
        $this->assertSame([null, false], [$repository->refresh()->installation_id, $repository->private]);
    }

    public function test_without_the_setup_only_public_repositories_are_offered(): void
    {
        $this->actingAs($this->aya)->get($this->page)->assertSee('Connect with GitHub');
        config(['services.github.private_key' => null]);
        $this->get($this->page)->assertOk()->assertDontSee('Connect with GitHub')->assertSee('Private repository?')->assertSee('Public repository');
        $this->post(route('work.github.signin', [$this->team, 'connect']))->assertNotFound();
    }

    public function test_a_finished_project_cannot_start_a_sign_in(): void
    {
        $this->team->project->forceFill(['status' => 'archived'])->save();
        $this->actingAs($this->aya)->from('/')->post(route('work.github.signin', [$this->team, 'connect']))->assertRedirect('/');
        Http::assertNothingSent();
    }

    public function test_the_admin_registers_milestone_once_on_a_development_computer(): void
    {
        $admin = User::where('email', 'admin@demo.milestone.test')->firstOrFail();
        config(['services.github.client_id' => null]);
        $this->actingAs($admin)->get(route('admin.github'))->assertNotFound(); // not a development computer
        $this->get(route('admin.system'))->assertOk()->assertSee('Not set up');

        $folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'milestone-env-'.uniqid();
        mkdir($folder);
        file_put_contents($folder.'/.env', "APP_NAME=Milestone\r\nGITHUB_APP_SLUG=\r\n");
        $this->app['env'] = 'local';
        $this->app->useEnvironmentPath($folder)->loadEnvironmentFrom('.env');
        Http::fake(['api.github.com/app-manifests/once/conversions' => Http::response(['id' => 5, 'slug' => 'milestone-1234', 'client_id' => 'Iv1.new', 'client_secret' => 'abc123', 'pem' => "-----BEGIN\n"], 201)]);
        try {
            $html = $this->get(route('admin.github'))->assertOk()->getContent();
            preg_match('/state=(\w+)/', $html, $state);
            preg_match('/name="manifest" value="([^"]+)"/', $html, $manifest);
            $manifest = json_decode(html_entity_decode($manifest[1], ENT_QUOTES), true);
            $this->assertSame(['contents' => 'read', 'metadata' => 'read'], $manifest['default_permissions']);
            $this->assertContains(route('github.callback'), $manifest['callback_urls']);

            $this->get(route('admin.github.registered', ['code' => 'once', 'state' => 'wrong']))->assertSessionHasErrors('github');
            Http::assertNothingSent();
            preg_match('/state=(\w+)/', $this->get(route('admin.github'))->getContent(), $state);
            $this->get(route('admin.github.registered', ['code' => 'once', 'state' => $state[1]]))->assertRedirect(route('admin.system'))->assertSessionHasNoErrors();
            Http::assertSent(fn (Request $request) => $request->body() === '{}'); // GitHub refuses []
            $this->assertSame("APP_NAME=Milestone\r\nGITHUB_APP_SLUG=\"milestone-1234\"\r\nGITHUB_APP_CLIENT_ID=\"Iv1.new\"\r\nGITHUB_APP_CLIENT_SECRET=\"abc123\"\r\nGITHUB_APP_PRIVATE_KEY=\"".base64_encode("-----BEGIN\n")."\"\r\n", file_get_contents($folder.'/.env'));
            config(['services.github.client_id' => 'Iv1.new']);
            $this->get(route('admin.github'))->assertRedirect(route('admin.system'))->assertSessionHas('status');
            $this->assertThrows(fn () => EnvironmentFile::save(['GITHUB_APP_SLUG' => "x\nAPP_DEBUG=true"]));
        } finally {
            unlink($folder.'/.env');
            rmdir($folder);
        }
        $this->actingAs($this->aya)->get(route('admin.github'))->assertForbidden();
    }
}
