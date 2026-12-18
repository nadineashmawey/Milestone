<?php

namespace App\Http\Controllers;

use App\Models\ApprovedEmailDomain;
use App\Models\User;
use App\Support\DashboardRoute;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use App\Support\ZinaDemoData;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    /** NFR-10: this many wrong passwords for one account within LOCK_SECONDS stops sign-in to it for LOCK_SECONDS. */
    public const MAX_ATTEMPTS = 5;

    public const LOCK_SECONDS = 900;

    public function showLogin() { return view('auth.login'); }
    public function showRegister() { return view('auth.register'); }
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email:filter', 'max:255'],
            'password' => ['required', 'string', 'max:4096'],
        ]);

        // Counted for the account, whatever address the attempts come from, and the same for emails nobody has.
        $key = 'sign-in:'.strtolower($credentials['email']);
        if (RateLimiter::tooManyAttempts($key.':locked', 1)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key.':locked') / 60));

            return back()->withErrors(['email' => "Too many sign-in attempts. Try again in {$minutes} ".($minutes === 1 ? 'minute' : 'minutes').', or reset your password.'])->onlyInput('email');
        }

        if (! Auth::attempt(['email' => strtolower($credentials['email'])] + $credentials + ['status' => 'active'])) {
            if (RateLimiter::hit($key, self::LOCK_SECONDS) >= self::MAX_ATTEMPTS) {
                RateLimiter::hit($key.':locked', self::LOCK_SECONDS);
                RateLimiter::clear($key);
            }

            return back()->withErrors(['email' => 'These credentials do not match our records.'])->onlyInput('email');
        }
        RateLimiter::clear($key);

        // ACC-1: the email has to be confirmed first. A new link goes out each time, so an old one never blocks anyone.
        if (! $request->user()->hasVerifiedEmail()) {
            $user = $request->user();
            Auth::logout();
            $user->sendEmailVerificationNotification();

            return back()->withErrors(['email' => 'Confirm your email first. We sent a new link to '.$user->email.'.'])->onlyInput('email');
        }

        // NFR-11: with two-factor on, the password only opens the code step.
        if ($request->user()->two_factor_confirmed_at) {
            $id = $request->user()->id;
            Auth::logout();
            $request->session()->regenerate();
            $request->session()->put(TwoFactorController::PENDING, ['id' => $id, 'until' => now()->addMinutes(10)->getTimestamp()]);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();
        // Don't carry a prototype viewer or an old intended destination into a new login.
        $request->session()->forget(ZinaDemoData::SESSION_KEY);

        return redirect()->route(DashboardRoute::name($request->user()));
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:161', 'regex:/\A[^\p{C}]+\z/u'],
            'email' => ['required', 'string', 'email:filter', 'max:255', 'unique:users,email'],
            'account_type' => ['required', 'in:miu,independent'],
            'password' => ['required', 'confirmed', Password::min(8)->max(128)],
        ], [
            'name.regex' => 'Enter a name without control characters.',
            'email.unique' => 'An account already uses this email. Sign in instead or use another email.',
            'password.confirmed' => 'The passwords do not match. Check both fields and try again.',
            'password.min' => 'Use at least 8 characters for your password.',
            'password.max' => 'Use 128 characters or fewer for your password.',
        ]);

        // FR-01: the domains the Admin approved, on Users and roles.
        $domains = ApprovedEmailDomain::where('is_active', true)->pluck('domain')->all() ?: config('demo.university_domains', ['miuegypt.edu.eg']);
        if ($validated['account_type'] === 'miu' && ! in_array(strtolower(Str::afterLast($validated['email'], '@')), $domains, true)) {
            return back()->withErrors(['email' => 'Use your university email ending in @'.implode(' or @', $domains).'.'])->withInput($request->except('password', 'password_confirmation'));
        }

        $nameParts = preg_split('/\s+/', trim($validated['name']), 2, PREG_SPLIT_NO_EMPTY);
        $firstName = $nameParts[0] ?? '';
        $lastName = $nameParts[1] ?? '';

        $user = User::create([
            'name' => trim($validated['name']),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => strtolower($validated['email']),
            'password' => Hash::make($validated['password']),
            'role' => 'Student',
            'project_type' => $validated['account_type'],
            'status' => 'active',
        ]);

        event(new Registered($user)); // sends the confirmation link (ACC-1)

        return redirect()->route('login')->with('status', 'Your account is created. Open the link we sent to '.$user->email.' to confirm it, then sign in.');
    }

    public function verify(string $id, string $hash)
    {
        $user = User::find($id);
        abort_unless($user && hash_equals(sha1($user->getEmailForVerification()), $hash), 403);
        $user->markEmailAsVerified();

        return redirect()->route('login')->with('status', 'Your email is confirmed. You can sign in now.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
