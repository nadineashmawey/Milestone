<?php

namespace App\Http\Controllers;

use App\Jobs\RefreshGithubEvidence;
use App\Models\AuditLog;
use App\Models\GithubRepository;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** FR-101: connecting a team's public repository, and each member opting in or out of having commits counted. */
class GithubEvidenceController extends Controller
{
    public function connect(Request $request, Team $team): RedirectResponse
    {
        abort_unless($team->leader_id === $request->user()->id, 403);
        $request->merge(['repository' => preg_replace('#^(https?://)?(www\.)?github\.com/|(\.git)?/?$#i', '', trim((string) $request->input('repository')))]);
        $data = $request->validateWithBag('github', ['repository' => ['required', 'max:140', 'regex:/^[A-Za-z0-9-]{1,39}\/(?!\.{1,2}$)[A-Za-z0-9._-]{1,100}$/']],
            ['repository.*' => 'Enter a GitHub repository such as team-name/project.']);
        $repository = GithubRepository::firstOrNew(['team_id' => $team->id]);
        if ($repository->name !== $data['repository']) {
            $repository->fill(['name' => $data['repository'], 'linked_by' => $request->user()->id, 'synced_at' => null, 'failed_at' => null, 'failure' => null])->save();
            // Counts from another repository would be wrong here.
            $repository->contributors()->update(['commits' => null, 'last_commit_at' => null]);
            AuditLog::record($request->user(), 'github.connected', $team, ['repository' => $data['repository']]);
            RefreshGithubEvidence::dispatch($repository->id);
        }

        return back()->with('success', 'Connected '.$data['repository'].'. Each member can now choose to share their commits.');
    }

    public function disconnect(Request $request, Team $team): RedirectResponse
    {
        abort_unless($team->leader_id === $request->user()->id, 403);
        GithubRepository::where('team_id', $team->id)->delete();
        AuditLog::record($request->user(), 'github.disconnected', $team);

        return back()->with('success', 'Disconnected from GitHub. The commit counts were removed.');
    }

    public function share(Request $request, Team $team): RedirectResponse
    {
        abort_unless($team->members()->where('users.id', $request->user()->id)->exists(), 403);
        $repository = GithubRepository::where('team_id', $team->id)->firstOrFail();
        $data = $request->validateWithBag('github', ['username' => ['required', 'regex:/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})$/']], ['username.*' => 'Enter your GitHub username.']);
        if ($repository->contributors()->where('username', $data['username'])->where('user_id', '!=', $request->user()->id)->exists()) {
            return back()->withInput()->withErrors(['username' => 'A teammate already uses this username.'], 'github');
        }
        $repository->contributors()->updateOrCreate(['user_id' => $request->user()->id], ['username' => $data['username'], 'commits' => null, 'last_commit_at' => null]);
        RefreshGithubEvidence::dispatch($repository->id);

        return back()->with('success', 'Your commits will show here in a few minutes.');
    }

    public function unshare(Request $request, Team $team): RedirectResponse
    {
        GithubRepository::where('team_id', $team->id)->first()?->contributors()->where('user_id', $request->user()->id)->delete();

        return back()->with('success', 'Your commits are no longer counted.');
    }
}
