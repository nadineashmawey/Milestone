<?php

namespace App\Jobs;

use App\Models\GithubRepository;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Counts the commits of the members who opted in (FR-101). It only reads, and it only asks about their usernames.
 * It runs in the background and is retried, so GitHub being down never holds up the app (NFR-25). When it fails, the
 * earlier numbers stay and are marked as old; nothing is ever filled in by guessing.
 */
class RefreshGithubEvidence implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public int $timeout = 120;

    public int $uniqueFor = 3600;

    /** GitHub returns 100 commits a page; more than this many pages says little about one student's project work. */
    private const PAGES = 10;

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
        $repository = GithubRepository::with('contributors')->find($this->repositoryId);
        if (! $repository) {
            return;
        }
        $name = $repository->name;
        try {
            $found = $repository->contributors->mapWithKeys(fn ($person) => [$person->id => [$person->username, $this->count($name, $person->username)]]);
        } catch (Throwable $exception) {
            $status = $exception instanceof RequestException ? $exception->response->status() : null;
            GithubRepository::whereKey($repository->id)->where('name', $name)->update(['failed_at' => now(), 'failure' => match (true) {
                $status === 404 => 'GitHub can’t find this repository. Check the name, and that it’s public.',
                in_array($status, [403, 429], true) => 'GitHub’s hourly limit was reached. We’ll try again.',
                default => 'GitHub couldn’t be reached. We’ll try again.',
            }]);
            // A wrong name won't fix itself; everything else is worth another try.
            if ($status === 404) {
                return;
            }
            throw new RuntimeException('GitHub refresh failed for repository '.$repository->id.($status ? " with status {$status}" : ''));
        }
        // Someone may have opted out or changed their username or the repository while GitHub was answering.
        if (GithubRepository::whereKey($repository->id)->where('name', $name)->update(['synced_at' => now(), 'failed_at' => null, 'failure' => null])) {
            foreach ($found as $id => [$username, [$commits, $latest]]) {
                $repository->contributors()->whereKey($id)->where('username', $username)->update(['commits' => $commits, 'last_commit_at' => $latest]);
            }
        }
    }

    /** @return array{0: int, 1: \Illuminate\Support\Carbon|null} */
    private function count(string $repository, string $username): array
    {
        $total = 0;
        $latest = null;
        for ($page = 1; $page <= self::PAGES; $page++) {
            $response = $this->github()->get("/repos/{$repository}/commits", ['author' => $username, 'per_page' => 100, 'page' => $page]);
            if ($response->status() === 409) { // the repository is empty
                break;
            }
            $commits = $response->throw()->json();
            $latest ??= isset($commits[0]['commit']['author']['date']) ? now()->parse($commits[0]['commit']['author']['date']) : null;
            $total += count($commits);
            if (count($commits) < 100) {
                break;
            }
        }

        return [$total, $latest];
    }

    private function github(): PendingRequest
    {
        $request = Http::baseUrl('https://api.github.com')->acceptJson()->withUserAgent('Milestone')->timeout(15)->connectTimeout(5);

        return config('services.github.token') ? $request->withToken(config('services.github.token')) : $request;
    }
}
