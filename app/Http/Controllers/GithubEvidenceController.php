<?php

namespace App\Http\Controllers;

use App\Jobs\RefreshGithubEvidence;
use App\Models\AuditLog;
use App\Models\GithubRepository;
use App\Models\Team;
use App\Services\GithubCommits;
use App\Support\AcademicAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** FR-101: connecting a team's public repository by name (GithubSignInController has private ones), and each member opting in or out of having commits counted. */
class GithubEvidenceController extends Controller
{
    public function connect(Request $request, Team $team, GithubCommits $commits): RedirectResponse
    {
        abort_unless($team->leader_id === $request->user()->id, 403);
        $typed = is_string($request->input('repository')) ? trim($request->input('repository')) : '';
        $typed = preg_replace('#^(https?://)?(www\.)?github\.com/|(\.git)?/?$#i', '', $typed);
        // The address of a branch on GitHub works too.
        if (preg_match('#^([^/]+/[^/]+)/tree/(.+)$#', $typed, $parts)) {
            $typed = $parts[1];
            $request->merge(['branch' => $parts[2]]);
        }
        $request->merge(['repository' => $typed]);
        $data = $request->validateWithBag('github', [
            'repository' => ['required', 'max:140', 'regex:/^[A-Za-z0-9-]{1,39}\/(?!\.{1,2}$)[A-Za-z0-9._-]{1,100}$/'],
            'branch' => GithubCommits::BRANCH_RULES,
        ], ['repository.*' => 'Enter a GitHub repository such as team-name/project.', 'branch.*' => 'Enter a branch name such as develop, or leave it empty.']);
        // Changing only the branch keeps the access GitHub gave for a private repository.
        $current = GithubRepository::where('team_id', $team->id)->first();
        $kept = $current && strcasecmp($current->name, $data['repository']) === 0 ? $current : null;
        $commits->connect($team, $request->user(), $kept->name ?? $data['repository'], $data['branch'] ?? null, $kept?->installation_id, $kept->private ?? false);

        return back()->with('success', 'Connected '.$data['repository'].'. Each member can now choose to share their commits.');
    }

    public function disconnect(Request $request, Team $team): RedirectResponse
    {
        abort_unless($team->leader_id === $request->user()->id, 403);
        GithubRepository::where('team_id', $team->id)->delete();
        AuditLog::record($request->user(), 'github.disconnected', $team);

        return back()->with('success', 'Disconnected from GitHub. The commits were removed from Milestone.');
    }

    public function share(Request $request, Team $team, GithubCommits $commits): RedirectResponse
    {
        abort_unless($team->members()->where('users.id', $request->user()->id)->exists(), 403);
        $repository = GithubRepository::where('team_id', $team->id)->firstOrFail();
        $data = $request->validateWithBag('github', ['username' => ['bail', 'required', 'string', 'regex:/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})$/']], ['username.*' => 'Enter your GitHub username.']);
        if ($commits->taken($repository, $request->user(), $data['username'])) {
            return back()->withInput()->withErrors(['username' => 'A teammate already uses this username.'], 'github');
        }
        $commits->share($repository, $request->user(), $data['username']);

        return back()->with('success', 'You’re sharing your commits. Press Update now to read them straight away.');
    }

    /** Reads GitHub while the student waits, for anyone who can't wait for the hourly update. */
    public function refresh(Request $request, Team $team): RedirectResponse
    {
        abort_unless($team->members()->where('users.id', $request->user()->id)->exists(), 403);
        $repository = GithubRepository::where('team_id', $team->id)->firstOrFail();
        $waiting = $repository->contributors()->whereNull('commits')->exists();
        if (! $waiting && ! $repository->isStale() && $repository->synced_at?->greaterThan(now()->subMinute())) {
            return back()->with('success', 'The commits are already up to date.');
        }
        try {
            (new RefreshGithubEvidence($repository->id))->handle();
        } catch (RuntimeException) {
            // The page says what went wrong, and the hourly update tries again.
        }

        return $repository->refresh()->isStale() ? back() : back()->with('success', 'Commits updated from GitHub.');
    }

    /** The commits beside each milestone, for the team, its professor and its TA. */
    public function show(Request $request, Team $team, GithubCommits $commits): View
    {
        $user = $request->user();
        $project = $team->project;
        $role = strtolower($user->role);
        abort_unless($project && ($role === 'student'
            ? $project->status !== 'draft' && $team->members()->where('users.id', $user->id)->exists()
            : AcademicAccess::reads($user, $project)), 404);
        $repository = $commits->repository($team);
        $groups = $repository ? $commits->byMilestone($team, $repository) : collect();
        // One student's commits, chosen from the list of people.
        $person = is_string($request->query('student')) ? $repository?->contributors->firstWhere('user_id', (int) $request->query('student')) : null;
        if ($person) {
            $groups = $groups->map(fn ($group) => $group->where('github_contributor_id', $person->id)->values())->filter->isNotEmpty();
        }
        $all = $groups->flatten(1);

        return view('github.show', [
            'person' => $person,
            'all' => $all,
            'weeks' => $commits->weeks($all),
            'deadlines' => $project->isIndependent() ? collect() : $commits->deadlines($team),
            'missing' => $repository ? $team->members()->whereNotIn('users.id', $repository->contributors->pluck('user_id')->filter())->orderBy('name')->pluck('name') : collect(),
            'updates' => $role === 'student' && ! $project->isFinished(),
            'team' => $team,
            'repository' => $repository,
            'milestones' => $project->isIndependent() ? collect() : $project->milestones()->get(),
            'groups' => $groups,
            'back' => match ($role) {
                'student' => [$project->title, route('student.projects.show', $project->id)],
                'ta' => ['Reviews', route('ta.reviews')],
                default => ['Teams', route('professor.teams.index', ['project' => $project->id])],
            },
        ]);
    }

    public function unshare(Request $request, Team $team): RedirectResponse
    {
        GithubRepository::where('team_id', $team->id)->first()?->contributors()->where('user_id', $request->user()->id)->delete();

        return back()->with('success', 'Your commits are no longer counted.');
    }
}
