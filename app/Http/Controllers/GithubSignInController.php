<?php

namespace App\Http\Controllers;

use App\Models\GithubRepository;
use App\Models\Team;
use App\Services\GithubApp;
use App\Services\GithubCommits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * FR-101 for private repositories: the team leader signs in on GitHub and picks one, and any member can prove which
 * GitHub account is theirs the same way.
 */
class GithubSignInController extends Controller
{
    private const WAIT = 15; // minutes

    public function __construct(private GithubApp $github, private GithubCommits $commits)
    {
    }

    /** Sends someone to GitHub, to pick a repository ("connect") or to confirm their username ("share"). */
    public function start(Request $request, Team $team, string $purpose): RedirectResponse
    {
        abort_unless($this->github->configured(), 404);
        $this->allow($request, $team, $purpose);
        $attempt = ['state' => Str::random(40), 'verifier' => Str::random(64), 'team' => $team->id, 'purpose' => $purpose,
            'user' => $request->user()->id, 'until' => now()->addMinutes(self::WAIT)->getTimestamp()];
        $request->session()->put('github.attempt', $attempt);

        return redirect()->away($this->github->signInUrl($attempt['state'], $attempt['verifier'], route('github.callback')));
    }

    public function callback(Request $request): RedirectResponse
    {
        $attempt = $request->session()->pull('github.attempt');
        $state = $request->query('state');
        if (! $attempt || ! is_string($state) || ! hash_equals($attempt['state'], $state) || $attempt['user'] !== $request->user()->id || $attempt['until'] < now()->getTimestamp()) {
            return redirect()->route('student.projects.index')->withErrors(['github' => 'That GitHub sign-in is too old or didn’t start here. Open your project and try again.']);
        }
        $team = Team::with('project')->findOrFail($attempt['team']);
        $this->allow($request, $team, $attempt['purpose']);
        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            return $this->project($team)->withErrors(['repository' => 'You didn’t finish signing in on GitHub, so nothing changed.'], 'github');
        }

        $token = null;
        try {
            $token = $this->github->token($code, $attempt['verifier'], route('github.callback'));
            if ($attempt['purpose'] === 'share') {
                $username = $this->github->username($token);
            } else {
                $repositories = $this->github->repositories($token);
            }
        } catch (Throwable $exception) {
            // The message can hold the request, so only the kind of failure is recorded.
            Log::warning('A GitHub sign-in failed.', ['team' => $team->id, 'kind' => $exception::class]);

            return $this->project($team)->withErrors(['repository' => 'GitHub couldn’t finish the sign-in. Try again in a moment.'], 'github');
        } finally {
            if ($token) {
                $this->github->forget($token);
            }
        }

        if ($attempt['purpose'] === 'share') {
            $repository = GithubRepository::where('team_id', $team->id)->firstOrFail();
            if ($this->commits->taken($repository, $request->user(), $username, confirmed: true)) {
                return $this->project($team)->withErrors(['username' => 'A teammate already confirmed that '.$username.' is theirs.'], 'github');
            }
            $this->commits->share($repository, $request->user(), $username, confirmed: true);

            return $this->project($team)->with('success', 'GitHub confirmed that you are '.$username.'. Press Update now to read your commits.');
        }
        $request->session()->put('github.choices', ['team' => $team->id, 'user' => $request->user()->id, 'until' => now()->addMinutes(self::WAIT)->getTimestamp(), 'repositories' => $repositories]);

        return redirect()->route('work.github.choose', $team);
    }

    public function choose(Request $request, Team $team): View|RedirectResponse
    {
        $this->allow($request, $team, 'connect');
        $choices = $this->choices($request, $team);
        if ($choices === null) {
            return $this->project($team)->withErrors(['repository' => 'That list is too old. Connect with GitHub again.'], 'github');
        }
        $request->session()->put('github.waiting', $team->id);

        return view('github.choose', ['team' => $team, 'repositories' => $choices, 'accessUrl' => $this->github->accessUrl()]);
    }

    public function pick(Request $request, Team $team): RedirectResponse
    {
        $this->allow($request, $team, 'connect');
        $choices = $this->choices($request, $team);
        if ($choices === null) {
            return $this->project($team)->withErrors(['repository' => 'That list is too old. Connect with GitHub again.'], 'github');
        }
        $data = $request->validate([
            'repository' => ['bail', 'required', 'string'],
            'branch' => GithubCommits::BRANCH_RULES,
        ], ['repository.*' => 'Choose a repository.', 'branch.*' => 'Enter a branch name such as develop, or leave it empty.']);
        // Only what GitHub said this person can open, never just what the form sent.
        $chosen = collect($choices)->firstWhere('name', $data['repository']);
        if (! $chosen) {
            return back()->withInput()->withErrors(['repository' => 'Choose a repository from the list.']);
        }
        $this->commits->connect($team, $request->user(), $chosen['name'], $data['branch'] ?? null, $chosen['installation'], $chosen['private']);
        $request->session()->forget(['github.choices', 'github.waiting']);

        return $this->project($team)->with('success', 'Connected '.$chosen['name'].'. Each member can now choose to share their commits.');
    }

    /** GitHub sends people here after they change what Milestone may read. The address proves nothing, so they sign in again. */
    public function installed(Request $request): View|RedirectResponse
    {
        $team = Team::with('project')->find($request->session()->get('github.waiting'));
        if (! $team || $team->leader_id !== $request->user()->id || ! $this->github->configured()) {
            return redirect()->route('student.projects.index')->with('status', 'GitHub saved your choice. The team leader can connect the repository from the project page.');
        }

        return view('github.installed', ['team' => $team]);
    }

    private function allow(Request $request, Team $team, string $purpose): void
    {
        $user = $request->user();
        abort_unless($purpose === 'connect' ? $team->leader_id === $user->id : $team->members()->where('users.id', $user->id)->exists(), 403);
        abort_if($team->project === null || $team->project->isFinished(), 403);
        abort_if($purpose === 'share' && ! GithubRepository::where('team_id', $team->id)->exists(), 404);
    }

    /** @return list<array{name: string, private: bool, installation: int, branch: string}>|null */
    private function choices(Request $request, Team $team): ?array
    {
        $choices = $request->session()->get('github.choices');

        return $choices && $choices['team'] === $team->id && $choices['user'] === $request->user()->id && $choices['until'] >= now()->getTimestamp() ? $choices['repositories'] : null;
    }

    private function project(Team $team): RedirectResponse
    {
        return redirect()->to(route('student.projects.show', $team->project_id).'#github');
    }
}
