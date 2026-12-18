<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TwoFactor;
use App\Support\DashboardRoute;
use App\Support\ZinaDemoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/** NFR-11: the Admin's Security page, and the second step at sign-in for anyone who turned it on. */
class TwoFactorController extends Controller
{
    /** The password step leaves the account's id here; nobody is signed in until the code is right. */
    public const PENDING = 'two_factor.pending';

    public function __construct(private TwoFactor $twoFactor)
    {
    }

    public function settings(Request $request): View
    {
        return view('admin.security', ['user' => $request->user(), 'link' => $request->user()->two_factor_secret ? $this->twoFactor->link($request->user()) : null]);
    }

    public function begin(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        abort_if($request->user()->two_factor_confirmed_at, 422, 'Two-factor authentication is already on.');
        $this->twoFactor->begin($request->user());

        return redirect()->route('admin.security');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);
        $codes = $this->twoFactor->confirm($request->user(), preg_replace('/\s/', '', $request->string('code')));

        return $codes
            ? redirect()->route('admin.security')->with('recovery_codes', $codes)
            : back()->withErrors(['code' => 'That code isn’t right. Check the time on your phone and type the newest code.']);
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $this->twoFactor->disable($request->user());

        return redirect()->route('admin.security')->with('status', 'Two-factor authentication is off.');
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('auth.two-factor') : redirect()->route('login');
    }

    public function answer(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $this->pending($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => 'Sign in again to get a new code step.']);
        }
        $key = 'two-factor:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, AuthController::MAX_ATTEMPTS)) {
            return back()->withErrors(['code' => 'Too many wrong codes. Try again in 15 minutes.']);
        }
        if (! $this->twoFactor->verify($user, $request->string('code'))) {
            RateLimiter::hit($key, AuthController::LOCK_SECONDS);

            return back()->withErrors(['code' => 'That code isn’t right. Type the newest code from your app, or a recovery code.']);
        }
        RateLimiter::clear($key);
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget([self::PENDING, ZinaDemoData::SESSION_KEY]);

        return redirect()->route(DashboardRoute::name($user));
    }

    private function pending(Request $request): ?User
    {
        $pending = $request->session()->get(self::PENDING);

        return $pending && $pending['until'] > now()->getTimestamp() ? User::where('status', 'active')->find($pending['id']) : null;
    }
}
