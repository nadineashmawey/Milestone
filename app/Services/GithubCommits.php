<?php

namespace App\Services;

use App\Models\GithubCommit;
use App\Models\GithubRepository;
use App\Models\Team;
use App\Models\TeamDeadline;
use Illuminate\Support\Collection;

/** Puts a team's shared commits beside the milestone they were made for (FR-101). It never affects a grade. */
class GithubCommits
{
    public function repository(Team $team): ?GithubRepository
    {
        return GithubRepository::with('contributors.user:id,name')->where('team_id', $team->id)->first();
    }

    /**
     * Newest first. A commit belongs to the first milestone that was still open when it was made, counting the
     * team's own extensions. Key 0 holds what came after the last deadline, or everything when there are no milestones.
     *
     * @return Collection<int, Collection<int, GithubCommit>>
     */
    public function byMilestone(Team $team, GithubRepository $repository): Collection
    {
        $extended = TeamDeadline::where('team_id', $team->id)->get()->pluck('due_at', 'milestone_id');
        $deadlines = $team->project->milestones()->get()->mapWithKeys(fn ($milestone) => [$milestone->id => $extended[$milestone->id] ?? $milestone->due_at])
            ->filter()->sortBy(fn ($due) => $due->getTimestamp());

        return GithubCommit::whereIn('github_contributor_id', $repository->contributors->modelKeys())->orderByDesc('committed_at')->orderByDesc('id')->get()
            ->each(fn (GithubCommit $commit) => $commit->setRelation('contributor', $repository->contributors->find($commit->github_contributor_id)))
            ->groupBy(fn (GithubCommit $commit) => $deadlines->search(fn ($due) => $commit->committed_at->lessThanOrEqualTo($due)) ?: 0);
    }
}
