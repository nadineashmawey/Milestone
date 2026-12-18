<?php

namespace Tests\Feature;

use App\Jobs\RefreshGithubEvidence;
use App\Models\GithubCommit;
use App\Models\GithubRepository;
use App\Models\Project;
use App\Models\Team;
use App\Models\TeamDeadline;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Commits beside each milestone, read-only and opt-in (FR-101, SC-09). GitHub is replaced by canned answers. */
class GithubCommitsTest extends TestCase
{
    use RefreshDatabase;

    private User $aya;

    private Project $project;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Queue::fake();
        $this->aya = User::where('email', 'student@demo.milestone.test')->firstOrFail();
        $this->project = Project::where('title', 'Software Engineering Capstone')->firstOrFail();
        $this->team = $this->project->teams()->whereHas('members', fn ($q) => $q->where('users.id', $this->aya->id))->firstOrFail();
    }

    private function commit(string $sha, string $date, string $message = 'Work', int $parents = 1): array
    {
        return ['sha' => $sha, 'parents' => array_fill(0, $parents, ['sha' => 'x']), 'commit' => ['message' => $message, 'author' => ['date' => $date]]];
    }

    private function connect(?string $branch = null): GithubRepository
    {
        $repository = GithubRepository::create(['team_id' => $this->team->id, 'name' => 'team-one/capstone', 'branch' => $branch]);
        $repository->contributors()->create(['user_id' => $this->aya->id, 'username' => 'aya-h']);

        return $repository;
    }

    private function refresh(): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->aya)->from('/student/projects/'.$this->project->id)->post(route('work.github.refresh', $this->team));
    }

    public function test_each_commit_appears_beside_the_milestone_it_was_made_for(): void
    {
        $repository = $this->connect();
        $milestones = $this->project->milestones()->orderBy('position')->get();
        $this->assertGreaterThanOrEqual(3, $milestones->count());
        $at = fn ($date) => $date->copy()->utc()->format('Y-m-d\TH:i:s\Z');
        Http::fake(['api.github.com/*' => Http::response([
            $this->commit('after', $at($milestones->last()->due_at->addDay()), 'Tidy up later'),
            $this->commit('third', $at($milestones[1]->due_at->addMinute()), 'Start the final demo'),
            $this->commit('second', $at($milestones[1]->due_at), "Add the class diagram\n\nLonger text that isn't shown"),
            $this->commit('merge', $at($milestones[1]->due_at), 'Merge branch main', 2),
            $this->commit('first', $at($milestones[0]->due_at->subDay()), '<b>Write</b> the proposal'),
        ])]);
        $this->refresh()->assertRedirect()->assertSessionHas('success', 'Commits updated from GitHub.');

        $this->assertSame(4, $repository->contributors()->first()->commits);
        $groups = app(\App\Services\GithubCommits::class);
        $shas = fn () => $groups->byMilestone($this->team->fresh(), $groups->repository($this->team))->map(fn ($commits) => $commits->pluck('sha')->all())->all();
        $this->assertEquals([0 => ['after'], $milestones[2]->id => ['third'], $milestones[1]->id => ['second'], $milestones[0]->id => ['first']], $shas());

        $this->get(route('teams.github', $this->team))->assertOk()->assertSee('Add the class diagram')->assertDontSee('Longer text')
            ->assertSee('<b>Write</b> the proposal')->assertDontSee('<b>Write</b>', false)->assertSee('After the last deadline')
            ->assertSee('https://github.com/team-one/capstone/commit/second');
        $this->get(route('student.milestones.index', $this->project->id))->assertOk()->assertSee('Add the class diagram')->assertSee('Open GitHub commits');

        // An extension moves the work done in the extra time to the milestone it was for.
        TeamDeadline::create(['team_id' => $this->team->id, 'milestone_id' => $milestones[1]->id, 'due_at' => $milestones[1]->due_at->addHour()]);
        $this->assertSame(['third', 'second'], $shas()[$milestones[1]->id]);
    }

    public function test_updating_again_replaces_the_commits_and_never_doubles_them(): void
    {
        $repository = $this->connect('phase2');
        Http::fakeSequence('api.github.com/*')
            ->push([$this->commit('b', '2026-10-02T10:00:00Z'), $this->commit('a', '2026-10-01T10:00:00Z')])
            ->push([$this->commit('c', '2026-10-03T10:00:00+02:00'), $this->commit('a', '2026-10-01T10:00:00Z')]);
        $this->refresh();
        $this->refresh()->assertSessionHas('success', 'The commits are already up to date.');
        Http::assertSentCount(1);
        $this->travel(2)->minutes();
        $this->refresh();
        $this->assertEqualsCanonicalizing(['a', 'c'], GithubCommit::pluck('sha')->all());
        $this->assertSame('2026-10-03 08:00:00', $repository->contributors()->first()->last_commit_at->utc()->toDateTimeString());
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sha=phase2') && str_contains($request->url(), 'author=aya-h'));
    }

    public function test_more_than_one_page_of_commits_is_read(): void
    {
        $repository = $this->connect();
        Http::fakeSequence('api.github.com/*')
            ->push(array_map(fn ($i) => $this->commit("p1-$i", '2026-10-02T10:00:00Z'), range(1, 100)))
            ->push(array_map(fn ($i) => $this->commit("p2-$i", '2026-10-01T10:00:00Z'), range(1, 30)));
        $this->refresh();
        $this->assertSame(130, $repository->contributors()->first()->commits);
        $this->get(route('teams.github', $this->team))->assertOk()->assertSee('These are the newest 50');
    }

    /** @return array<string, array{int, array<string, string>, string}> */
    public static function failures(): array
    {
        return [
            'wrong name' => [404, [], 'can’t find this repository'],
            'limit reached' => [403, [], 'hourly limit was reached'],
            'bad key' => [401, [], 'access key'],
            'GitHub down' => [503, [], 'couldn’t be reached'],
        ];
    }

    #[DataProvider('failures')]
    public function test_when_github_fails_the_page_says_so_and_keeps_what_it_had(int $status, array $headers, string $message): void
    {
        $repository = $this->connect();
        $person = $repository->contributors()->first();
        $person->history()->create(['sha' => 'old', 'message' => 'Earlier work', 'committed_at' => '2026-10-01 10:00:00']);
        $person->update(['commits' => 1]);
        $repository->update(['synced_at' => now()->subDay()]);
        Http::fake(['*' => Http::response('', $status, $headers)]);
        $this->refresh()->assertRedirect()->assertSessionMissing('success');
        $this->get(route('student.projects.show', $this->project))->assertOk()->assertSee($message)->assertSee('These numbers may be old')->assertSee('1 commit');
        $this->get(route('teams.github', $this->team))->assertOk()->assertSee('Earlier work');
        $this->get(route('student.milestones.index', $this->project->id))->assertOk()->assertSee('may be old');
    }

    public function test_no_connection_and_an_empty_repository_are_handled(): void
    {
        $repository = $this->connect();
        Http::fake(['*' => Http::failedConnection()]);
        $this->refresh()->assertRedirect();
        $this->get(route('student.projects.show', $this->project))->assertOk()->assertSee('GitHub couldn’t be read')->assertSee('waiting for GitHub');

        $this->app->forgetInstance(\Illuminate\Http\Client\Factory::class);
        Http::clearResolvedInstances();
        Http::fake(['*' => Http::response(['message' => 'Git Repository is empty.'], 409)]);
        $this->refresh();
        $this->assertSame(0, $repository->contributors()->first()->commits);
        $this->get(route('student.projects.show', $this->project))->assertOk()->assertSee('GitHub has no commits by aya-h');
    }

    public function test_connecting_accepts_an_address_and_a_branch_and_refuses_anything_else(): void
    {
        $this->actingAs($this->aya);
        $url = route('work.github.connect', $this->team);
        foreach (['not a repo', 'https://gitlab.com/a/b', 'a/..', '../../user', ['x'], ''] as $bad) {
            $this->post($url, ['repository' => $bad])->assertSessionHasErrorsIn('github', 'repository');
        }
        $this->post($url, ['repository' => 'a/b', 'branch' => 'x y'])->assertSessionHasErrorsIn('github', 'branch');
        $this->post($url, ['repository' => 'a/b', 'branch' => ['x']])->assertSessionHasErrorsIn('github', 'branch');
        $this->assertSame(0, GithubRepository::count());

        $this->post($url, ['repository' => 'https://github.com/team-one/capstone/tree/feature/login'])->assertSessionHasNoErrors();
        $repository = GithubRepository::firstOrFail();
        $this->assertSame(['team-one/capstone', 'feature/login'], [$repository->name, $repository->branch]);

        // Another branch starts again from nothing.
        $person = $repository->contributors()->create(['user_id' => $this->aya->id, 'username' => 'aya-h', 'commits' => 1]);
        $person->history()->create(['sha' => 'old', 'message' => 'Old', 'committed_at' => now()]);
        $this->post($url, ['repository' => 'team-one/capstone', 'branch' => ''])->assertSessionHasNoErrors();
        $this->assertNull($person->fresh()->commits);
        $this->assertSame(0, GithubCommit::count());
    }

    public function test_sharing_is_each_members_own_choice_and_stopping_removes_the_commits(): void
    {
        $repository = $this->connect();
        $repository->contributors()->first()->history()->create(['sha' => 'old', 'message' => 'Old', 'committed_at' => now()]);
        $mate = $this->team->members()->where('users.id', '!=', $this->aya->id)->firstOrFail();
        $this->actingAs($mate);
        $this->post(route('work.github.share', $this->team), ['username' => 'AYA-H'])->assertSessionHasErrorsIn('github', 'username');
        $this->post(route('work.github.share', $this->team), ['username' => ['x']])->assertSessionHasErrorsIn('github', 'username');
        $this->post(route('work.github.connect', $this->team), ['repository' => 'a/b'])->assertForbidden();
        $this->delete(route('work.github.unshare', $this->team));
        $this->assertSame(1, GithubCommit::count());
        $this->actingAs($this->aya)->delete(route('work.github.unshare', $this->team));
        $this->assertSame(0, GithubCommit::count());
    }

    public function test_someone_who_left_is_no_longer_read_but_keeps_earlier_commits(): void
    {
        $repository = $this->connect();
        $mate = $this->team->members()->where('users.id', '!=', $this->aya->id)->firstOrFail();
        $left = $repository->contributors()->create(['user_id' => $mate->id, 'username' => 'mate', 'commits' => 3]);
        $this->team->members()->detach($mate->id);
        Http::fake(['*' => Http::response([])]);
        (new RefreshGithubEvidence($repository->id))->handle();
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'author=mate'));
        $this->assertSame(3, $left->fresh()->commits);
    }

    public function test_only_the_team_its_professor_and_its_ta_can_see_the_commits(): void
    {
        $this->connect();
        $page = route('teams.github', $this->team);
        $this->get($page)->assertRedirect(route('login'));
        foreach (['student@demo.milestone.test', 'professor@demo.milestone.test', 'ta@demo.milestone.test'] as $email) {
            $this->actingAs(User::where('email', $email)->firstOrFail())->get($page)->assertOk()->assertSee('GitHub commits');
        }
        $this->actingAs(User::where('email', 'admin@demo.milestone.test')->firstOrFail())->get($page)->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'Professor', 'status' => 'active']))->get($page)->assertNotFound();
        $other = $this->project->teams()->whereKeyNot($this->team->id)->whereHas('members')->firstOrFail()->members()->firstOrFail();
        $this->actingAs($other)->get($page)->assertNotFound();
        $this->post(route('work.github.refresh', $this->team))->assertForbidden();
        $this->actingAs(User::where('email', 'professor@demo.milestone.test')->firstOrFail())->post(route('work.github.refresh', $this->team))->assertForbidden();
    }

    public function test_an_independent_project_lists_its_commits_without_milestones(): void
    {
        $project = Project::where('title', 'Campus Navigation App')->firstOrFail();
        $team = $project->teams()->firstOrFail();
        $owner = $team->leader;
        $repository = GithubRepository::create(['team_id' => $team->id, 'name' => 'team-one/campus', 'synced_at' => now()]);
        $repository->contributors()->create(['user_id' => $owner->id, 'username' => 'owner', 'commits' => 1])
            ->history()->create(['sha' => 'one', 'message' => 'Draw the map', 'committed_at' => now()]);
        $this->actingAs($owner)->get(route('teams.github', $team))->assertOk()->assertSee('All commits')->assertSee('Draw the map')->assertDontSee('After the last deadline');
        $this->actingAs(User::where('email', 'professor@demo.milestone.test')->firstOrFail())->get(route('teams.github', $team))->assertNotFound();
    }

    public function test_the_page_sums_up_the_team_and_can_show_one_student(): void
    {
        $repository = $this->connect();
        $mate = $this->team->members()->where('users.id', '!=', $this->aya->id)->firstOrFail();
        $other = $repository->contributors()->create(['user_id' => $mate->id, 'username' => 'mate', 'commits' => 1]);
        $aya = $repository->contributors()->where('username', 'aya-h')->firstOrFail();
        $aya->update(['commits' => 2]);
        foreach ([[$aya, 'a1', 'Draw the screens', '2026-09-20 10:00'], [$aya, 'a2', 'Write the plan', '2026-09-21 10:00'], [$other, 'b1', 'Build the database', '2026-10-05 10:00']] as [$person, $sha, $message, $date]) {
            GithubCommit::create(['github_contributor_id' => $person->id, 'sha' => $sha, 'message' => $message, 'committed_at' => $date]);
        }
        $page = route('teams.github', $this->team);
        $this->actingAs($this->aya)->get($page)->assertOk()->assertSee('Draw the screens')->assertSee('Build the database')
            ->assertSee('Not sharing: ')->assertSee('Week of Oct 5: 1')->assertSee('Week of Sep 14: 1')->assertSee('Update now');
        $this->get($page.'?student='.$mate->id)->assertOk()->assertSee('Build the database')->assertDontSee('Draw the screens')->assertSee('Show everyone');
        foreach (['?student=999999', '?student[]=1', '?student='] as $odd) {
            $this->get($page.$odd)->assertOk()->assertSee('Draw the screens')->assertDontSee('Show everyone');
        }
        $this->actingAs(User::where('email', 'professor@demo.milestone.test')->firstOrFail())->get($page)->assertOk()->assertSee('Draw the screens')->assertDontSee('Update now');
    }
}
