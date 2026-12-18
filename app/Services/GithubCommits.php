<?php

namespace App\Services;

use App\Jobs\RefreshGithubEvidence;
use App\Models\AuditLog;
use App\Models\GithubCommit;
use App\Models\GithubRepository;
use App\Models\Team;
use App\Models\TeamDeadline;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Puts a team's shared commits beside the milestone they were made for (FR-101). It never affects a grade. */
class GithubCommits
{
    public const BRANCH_RULES = ['bail', 'nullable', 'string', 'max:100', 'regex:/^(?!.*\.\.)[A-Za-z0-9._\/#+-]+$/'];

    /** Private repositories need the installation GitHub gave for them; public ones are read without it. */
    public function connect(Team $team, User $leader, string $name, ?string $branch, ?int $installation = null, bool $private = false): void
    {
        $repository = GithubRepository::firstOrNew(['team_id' => $team->id]);
        $same = $repository->exists && $repository->name === $name && $repository->branch === $branch;
        if ($same && $repository->installation_id === $installation && $repository->private === $private) {
            return;
        }
        DB::transaction(function () use ($repository, $same, $team, $leader, $name, $branch, $installation, $private) {
            $repository->fill(['name' => $name, 'branch' => $branch, 'installation_id' => $installation, 'private' => $private, 'linked_by' => $leader->id, 'failed_at' => null, 'failure' => null]);
            if (! $same) {
                $repository->synced_at = null;
            }
            $repository->save();
            if (! $same) {
                // Commits from another repository or branch would be wrong here.
                GithubCommit::whereIn('github_contributor_id', $repository->contributors()->pluck('id'))->delete();
                $repository->contributors()->update(['commits' => null, 'last_commit_at' => null]);
            }
            AuditLog::record($leader, 'github.connected', $team, ['repository' => $name]);
        });
        RefreshGithubEvidence::dispatch($repository->id);
    }

    /** Whether a teammate already shares as this username, or with $confirmed, has proved it's theirs. */
    public function taken(GithubRepository $repository, User $student, string $username, bool $confirmed = false): bool
    {
        return $this->others($repository, $student, $username)->contains(fn ($person) => ! $confirmed || $person->confirmed_at !== null);
    }

    public function share(GithubRepository $repository, User $student, string $username, bool $confirmed = false): void
    {
        if ($confirmed) {
            // GitHub proved whose account this is, so a teammate who only typed it loses it.
            $this->others($repository, $student, $username)->each->delete();
        }
        $person = $repository->contributors()->updateOrCreate(['user_id' => $student->id], ['username' => $username, 'confirmed_at' => $confirmed ? now() : null, 'commits' => null, 'last_commit_at' => null]);
        $person->history()->delete();
        RefreshGithubEvidence::dispatch($repository->id);
    }

    private function others(GithubRepository $repository, User $student, string $username): Collection
    {
        return $repository->contributors()->where('user_id', '!=', $student->id)->get()->filter(fn ($person) => strcasecmp($person->username, $username) === 0);
    }

    public function repository(Team $team): ?GithubRepository
    {
        return GithubRepository::with('contributors.user:id,name')->where('team_id', $team->id)->first();
    }

    /**
     * When each milestone closes for this team, counting its own extensions, earliest first.
     *
     * @return Collection<int, \Carbon\CarbonInterface>
     */
    public function deadlines(Team $team): Collection
    {
        $extended = TeamDeadline::where('team_id', $team->id)->get()->pluck('due_at', 'milestone_id');

        return $team->project->milestones()->get()->mapWithKeys(fn ($milestone) => [$milestone->id => $extended[$milestone->id] ?? $milestone->due_at])
            ->filter()->sortBy(fn ($due) => $due->getTimestamp());
    }

    /**
     * How many commits each week had, over the twelve weeks up to the latest one.
     *
     * @param  Collection<int, GithubCommit>  $commits
     * @return list<array{start: \Carbon\CarbonInterface, count: int}>
     */
    public function weeks(Collection $commits): array
    {
        if ($commits->isEmpty()) {
            return [];
        }
        $last = $commits->max('committed_at')->copy()->startOfWeek();
        $counts = $commits->countBy(fn (GithubCommit $commit) => $commit->committed_at->copy()->startOfWeek()->toDateString());

        return array_map(function (int $ago) use ($last, $counts) {
            $start = $last->copy()->subWeeks($ago);

            return ['start' => $start, 'count' => $counts[$start->toDateString()] ?? 0];
        }, range(11, 0));
    }

    /**
     * Newest first. A commit belongs to the first milestone that was still open when it was made, counting the
     * team's own extensions. Key 0 holds what came after the last deadline, or everything when there are no milestones.
     *
     * @return Collection<int, Collection<int, GithubCommit>>
     */
    public function byMilestone(Team $team, GithubRepository $repository): Collection
    {
        $deadlines = $this->deadlines($team);

        return GithubCommit::whereIn('github_contributor_id', $repository->contributors->modelKeys())->orderByDesc('committed_at')->orderByDesc('id')->get()
            ->each(fn (GithubCommit $commit) => $commit->setRelation('contributor', $repository->contributors->find($commit->github_contributor_id)))
            ->groupBy(fn (GithubCommit $commit) => $deadlines->search(fn ($due) => $commit->committed_at->lessThanOrEqualTo($due)) ?: 0);
    }
}
