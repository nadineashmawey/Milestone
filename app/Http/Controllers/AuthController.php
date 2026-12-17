<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\DashboardRoute;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use App\Support\ZinaDemoData;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    /** NFR-20: after this many wrong passwords for one email from one address, sign-in pauses for LOCK_SECONDS. */
    public const MAX_ATTEMPTS = 5;

    public const LOCK_SECONDS = 300;

    public function showLogin() { return view('auth.login'); }
    public function showRegister() { return view('auth.register'); }
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email:filter', 'max:255'],
            'password' => ['required', 'string', 'max:4096'],
        ]);

        $key = 'sign-in:'.strtolower($credentials['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

            return back()->withErrors(['email' => "Too many sign-in attempts. Try again in {$minutes} ".($minutes === 1 ? 'minute' : 'minutes').', or reset your password.'])->onlyInput('email');
        }

        if (! Auth::attempt(['email' => strtolower($credentials['email'])] + $credentials + ['status' => 'active'], $request->boolean('remember'))) {
            RateLimiter::hit($key, self::LOCK_SECONDS);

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

        if ($validated['account_type'] === 'miu' && ! str_ends_with(strtolower($validated['email']), '@miuegypt.edu.eg')) {
            return back()->withErrors(['email' => 'Use your MIU email ending in @miuegypt.edu.eg.'])->withInput($request->except('password', 'password_confirmation'));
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
