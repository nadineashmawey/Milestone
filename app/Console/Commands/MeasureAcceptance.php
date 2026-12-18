<?php

namespace App\Console\Commands;

use App\Models\SubmissionVersion;
use App\Models\Team;
use Database\Seeders\AcceptanceSeeder;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/** Measures NFR-01, NFR-02 and NFR-04 with 20 people at once on the acceptance dataset. */
class MeasureAcceptance extends Command
{
    private const PEOPLE = 20;

    protected $signature = 'acceptance:measure {--url=http://127.0.0.1:8001 : Where Milestone is running} {--rounds=5 : How often each page is loaded}';

    protected $description = 'Measure response times with 20 people at once (needs the acceptance dataset)';

    /** @var Collection<int, array{team: Team, cookies: CookieJar, token: string}> */
    private Collection $people;

    public function handle(): int
    {
        // One leader per project, so no two people share a team.
        $teams = Team::where('name', 'Team 1')->whereHas('leader', fn ($query) => $query->where('email', 'like', '%@load.milestone.test'))
            ->with(['leader', 'project.milestones'])->orderBy('id')->get()->unique('leader_id')->take(self::PEOPLE)->values();
        if (app()->environment('production') || $teams->count() < self::PEOPLE) {
            $this->error('Load the dataset into a separate, empty database first: php artisan db:seed --class='.class_basename(AcceptanceSeeder::class));

            return self::FAILURE;
        }

        $this->info('Signing in '.self::PEOPLE.' people…');
        $this->people = $teams->map(fn (Team $team) => $this->signIn($team));

        $lists = $details = collect();
        for ($round = 0; $round < (int) $this->option('rounds'); $round++) {
            foreach (['/student/projects', '/student/projects?q=load', '/student/tasks'] as $path) {
                $lists = $lists->merge($this->together(fn ($pool, $person) => $this->as($pool, $person)->get($path)));
            }
            $details = $details->merge($this->together(fn ($pool, $person) => $this->as($pool, $person)->get('/student/projects/'.$person['team']->project_id.'/milestones')));
        }

        $file = str_repeat('Milestone ', 104858); // 1 MB of text
        $before = SubmissionVersion::count();
        $start = microtime(true);
        $this->together(fn ($pool, $person) => $this->as($pool, $person)->attach('files[]', $file, 'report.txt')->post(route('student.milestone-submissions.store', absolute: false), [
            '_token' => $person['token'], 'team_id' => $person['team']->id, 'milestone_id' => $person['team']->project->milestones->first()->id,
        ]));
        $uploadSeconds = microtime(true) - $start;

        $passed = [
            $this->report('NFR-01 search and lists', $lists, 2.0),
            $this->report('NFR-02 submission and file lists', $details, 3.0),
            $this->uploads(SubmissionVersion::count() - $before, $uploadSeconds),
        ];

        return in_array(false, $passed, true) ? self::FAILURE : self::SUCCESS;
    }

    /** @return array{team: Team, cookies: CookieJar, token: string} */
    private function signIn(Team $team): array
    {
        $cookies = new CookieJar;
        $client = Http::baseUrl($this->option('url'))->withOptions(['cookies' => $cookies])->timeout(60);
        $token = $this->token($client->get('/sign-in'));
        $page = $client->asForm()->post('/sign-in', ['_token' => $token, 'email' => $team->leader->email, 'password' => config('demo.password')]);
        if (! str_contains((string) $page->effectiveUri(), '/student')) {
            $this->fail('Couldn’t sign in as '.$team->leader->email.'. Wait a minute and try again; sign-in allows 20 tries a minute.');
        }

        return ['team' => $team, 'cookies' => $cookies, 'token' => $this->token($page)];
    }

    private function token(Response $page): string
    {
        return preg_match('/name="csrf-token" content="([^"]+)"/', $page->body(), $found) ? $found[1] : '';
    }

    private function as(Pool $pool, array $person)
    {
        return $pool->baseUrl($this->option('url'))->withOptions(['cookies' => $person['cookies']])->timeout(120);
    }

    /** @return Collection<int, array{ok: bool, seconds: float}> */
    private function together(callable $request): Collection
    {
        $responses = Http::pool(fn (Pool $pool) => $this->people->map(fn (array $person) => $request($pool, $person))->all(), self::PEOPLE);

        return collect($responses)->values()->map(fn ($response) => $response instanceof Response
            ? ['ok' => $response->successful() && ! str_contains((string) $response->effectiveUri(), '/sign-in'), 'seconds' => (float) $response->transferStats?->getTransferTime()]
            : ['ok' => false, 'seconds' => INF]);
    }

    private function report(string $name, Collection $results, float $limit): bool
    {
        $failed = $results->where('ok', false)->count();
        $times = $results->where('ok', true)->pluck('seconds')->sort()->values();
        $p95 = $times->isEmpty() ? INF : $times[max(0, (int) ceil($times->count() * .95) - 1)];
        $passed = $failed === 0 && $p95 <= $limit;
        $this->line(sprintf('%s  %s: 95%% within %.2f s (limit %.0f s), %d requests, %d failed', $passed ? 'PASS' : 'FAIL', $name, $p95, $limit, $results->count(), $failed));

        return $passed;
    }

    /** Counts what reached the database, because a refused upload also answers with a normal page. */
    private function uploads(int $stored, float $seconds): bool
    {
        $passed = $stored === self::PEOPLE && $seconds <= 60;
        $this->line(sprintf('%s  NFR-04 uploads: %d of %d submissions with a 1 MB file in %.1f s (limit 60 s)', $passed ? 'PASS' : 'FAIL', $stored, self::PEOPLE, $seconds));

        return $passed;
    }
}
