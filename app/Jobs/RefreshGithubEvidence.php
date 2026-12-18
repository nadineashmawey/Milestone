<?php

namespace App\Jobs;

use App\Models\GithubCommit;
use App\Models\GithubRepository;
use App\Services\GithubApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Reads the commits of the members who opted in (FR-101). It only reads, and it only asks about their usernames.
 * It runs in the background and is retried, so GitHub being down never holds up the app (NFR-25). When it fails, the
 * earlier numbers stay and are marked as old; nothing is ever filled in by guessing.
 */
class RefreshGithubEvidence implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public int $timeout = 120;

    public int $uniqueFor = 3600;

    /** GitHub returns 100 commits a page; more than this many pages says little about one student's project work. */
    private const PAGES = 10;

    /** Lets the job read one private repository; empty for public ones. */
    private ?string $key = null;

    public function __construct(public int $repositoryId)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->repositoryId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(): void
    {
        $repository = GithubRepository::with(['contributors', 'team.members'])->find($this->repositoryId);
        if (! $repository) {
            return;
        }
        [$name, $branch] = [$repository->name, $repository->branch];
        // Someone who left the team keeps the commits read while they were on it.
        $people = $repository->contributors->whereIn('user_id', $repository->team->members->modelKeys());
        $same = fn () => GithubRepository::whereKey($repository->id)->where('name', $name)->where('branch', $branch);
        $entering = $repository->installation_id !== null;
        try {
            if ($entering) {
                $this->key = app(GithubApp::class)->repositoryToken($repository->installation_id, $name);
                $entering = false;
            }
            if ($people->isEmpty()) {
                $this->page($name, $branch, ['per_page' => 1]); // Nobody to read yet, but a wrong name should show now.
            }
            $found = $people->mapWithKeys(fn ($person) => [$person->id => [$person->username, $this->read($name, $branch, $person->username)]]);
        } catch (Throwable $exception) {
            $status = $exception instanceof RequestException ? $exception->response->status() : null;
            $this->key = null;
            $same()->update(['failed_at' => now(), 'failure' => match (true) {
                $entering && in_array($status, [403, 404, 422], true) => 'GitHub no longer lets Milestone read this repository. The team leader can connect it again.',
                $status === 404 && $repository->installation_id !== null => 'GitHub can’t find this repository or branch. Check the branch name, or connect it again.',
                $status === 404 => $branch ? 'GitHub can’t find this repository or branch. Check both names, and that the repository is public.' : 'GitHub can’t find this repository. Check the name, and that it’s public.',
                $status === 401 => 'GitHub refused Milestone’s access key. Ask the Admin to check it.',
                in_array($status, [403, 429], true) => 'GitHub’s hourly limit was reached. We’ll try again.',
                default => 'GitHub couldn’t be reached. We’ll try again.',
            }]);
            // A wrong name won't fix itself; everything else is worth another try.
            if ($status === 404 || ($entering && in_array($status, [403, 422], true))) {
                return;
            }
            throw new RuntimeException('GitHub refresh failed for repository '.$repository->id.($status ? " with status {$status}" : ''));
        }
        // Someone may have opted out or changed their username or the repository while GitHub was answering.
        DB::transaction(function () use ($repository, $same, $found) {
            if (! $same()->update(['synced_at' => now(), 'failed_at' => null, 'failure' => null])) {
                return;
            }
            foreach ($found as $id => [$username, $commits]) {
                $person = $repository->contributors()->whereKey($id)->where('username', $username)->lockForUpdate()->first();
                if (! $person) {
                    continue;
                }
                // Replaced as a whole, so commits removed from the branch disappear here too.
                $person->history()->delete();
                foreach (array_chunk($commits, 200) as $rows) {
                    GithubCommit::insert(array_map(fn ($row) => $row + ['github_contributor_id' => $id], $rows));
                }
                $person->update(['commits' => count($commits), 'last_commit_at' => collect($commits)->max('committed_at')]);
            }
        });
    }

    /**
     * One person's commits, without merges: those bring in work that is already counted.
     *
     * @return list<array{sha: string, message: string, committed_at: string}>
     */
    private function read(string $repository, ?string $branch, string $username): array
    {
        $found = [];
        for ($page = 1; $page <= self::PAGES; $page++) {
            $commits = $this->page($repository, $branch, ['author' => $username, 'per_page' => 100, 'page' => $page]);
            foreach ($commits as $commit) {
                if (count($commit['parents'] ?? []) > 1) {
                    continue;
                }
                $title = trim(explode("\n", trim($commit['commit']['message'] ?? ''))[0]);
                $found[$commit['sha']] = [
                    'sha' => $commit['sha'],
                    'message' => $title === '' ? 'No message' : mb_substr($title, 0, 200),
                    'committed_at' => now()->parse($commit['commit']['author']['date'])->setTimezone(config('app.timezone'))->toDateTimeString(),
                ];
            }
            if (count($commits) < 100) {
                break;
            }
        }

        return array_values($found);
    }

    /** @return list<array<string, mixed>> */
    private function page(string $repository, ?string $branch, array $query): array
    {
        $response = $this->github()->get("/repos/{$repository}/commits", $query + ($branch ? ['sha' => $branch] : []));

        // 409 means the repository is still empty.
        return $response->status() === 409 ? [] : $response->throw()->json();
    }

    private function github(): PendingRequest
    {
        $request = Http::baseUrl('https://api.github.com')->acceptJson()->withUserAgent('Milestone')->timeout(15)->connectTimeout(5);

        $key = $this->key ?? config('services.github.token');

        return $key ? $request->withToken($key) : $request;
    }
}
