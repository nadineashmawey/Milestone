<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\GithubApp;
use App\Support\EnvironmentFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Registers Milestone on GitHub once, so teams can connect private repositories. Only on a development computer, where
 * the app may write its own .env (NFR-36); docs/operations.md has the steps for a server.
 */
class AdminGithubController extends Controller
{
    public function __construct(private GithubApp $github)
    {
    }

    public function show(Request $request): View|RedirectResponse
    {
        abort_unless(app()->isLocal(), 404);
        if ($this->github->configured()) {
            return redirect()->route('admin.system')->with('status', 'Milestone is already registered on GitHub. Team leaders can connect private repositories.');
        }
        $request->session()->put('github.registration', $state = Str::random(40));

        return view('admin.github', ['state' => $state, 'manifest' => $this->github->registration($request->root(), route('admin.github.registered'))]);
    }

    public function registered(Request $request): RedirectResponse
    {
        abort_unless(app()->isLocal() && ! $this->github->configured(), 404);
        $expected = $request->session()->pull('github.registration');
        [$state, $code] = [$request->query('state'), $request->query('code')];
        if (! is_string($expected) || ! is_string($state) || ! is_string($code) || ! hash_equals($expected, $state)) {
            return redirect()->route('admin.system')->withErrors(['github' => 'That GitHub page is too old. Start again.']);
        }
        try {
            $app = $this->github->finishRegistration($code);
            EnvironmentFile::save([
                'GITHUB_APP_SLUG' => $app['slug'],
                'GITHUB_APP_CLIENT_ID' => $app['client_id'],
                'GITHUB_APP_CLIENT_SECRET' => $app['client_secret'],
                'GITHUB_APP_PRIVATE_KEY' => base64_encode($app['pem']),
            ]);
        } catch (Throwable $exception) {
            Log::error('Registering Milestone on GitHub failed.', ['kind' => $exception::class, 'status' => $exception instanceof RequestException ? $exception->response->status() : null]);

            return redirect()->route('admin.system')->withErrors(['github' => 'GitHub registered the app, but its settings couldn’t be saved. Delete it on GitHub, then try again.']);
        }
        /** @var User $admin */
        $admin = $request->user();
        AuditLog::record($admin, 'github.registered', $admin, ['app' => $app['slug']]);

        return redirect()->route('admin.system')->with('status', 'Milestone is registered on GitHub. Team leaders can now connect private repositories.');
    }
}
