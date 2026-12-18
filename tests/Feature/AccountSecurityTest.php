<?php

namespace Tests\Feature;

use App\Http\Controllers\AuthController;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** ACC-1, ACC-3, ACC-4, ACC-5, NFR-20 and NFR-23. */
class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_sessions_end_after_30_minutes_without_activity(): void
    {
        $this->assertSame(30, config('session.lifetime'));
        $this->assertTrue(config('session.http_only'));
    }

    public function test_a_new_account_confirms_its_email_before_it_can_sign_in(): void
    {
        Notification::fake();

        $this->post('/sign-up', [
            'name' => 'Mariam Adel', 'email' => 'Mariam.Adel@miuegypt.edu.eg', 'account_type' => 'miu',
            'password' => 'long-enough', 'password_confirmation' => 'long-enough',
        ])->assertRedirect(route('login'));
        $this->assertGuest();

        $user = User::where('email', 'mariam.adel@miuegypt.edu.eg')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmail::class);

        $this->post('/sign-in', ['email' => $user->email, 'password' => 'long-enough'])
            ->assertSessionHasErrors(['email' => 'Confirm your email first. We sent a new link to mariam.adel@miuegypt.edu.eg.']);
        $this->assertGuest();

        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($link)->assertRedirect(route('login'));
        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->post('/sign-in', ['email' => $user->email, 'password' => 'long-enough'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_tampered_confirmation_link_is_refused(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->email)]))->assertForbidden();
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1('someone@else.test')]))->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_repeated_wrong_passwords_pause_sign_in_for_that_email(): void
    {
        $user = User::factory()->create(['password' => Hash::make('right-password')]);

        foreach (range(1, AuthController::MAX_ATTEMPTS) as $attempt) {
            $this->post('/sign-in', ['email' => $user->email, 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        }

        $this->post('/sign-in', ['email' => $user->email, 'password' => 'right-password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertStringContainsString('Too many sign-in attempts', session('errors')->first('email'));
    }

    public function test_an_unknown_email_gets_the_same_answer_as_a_wrong_password(): void
    {
        $this->post('/sign-in', ['email' => 'nobody@miuegypt.edu.eg', 'password' => 'whatever1'])
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
    }

    public function test_a_password_can_be_reset_by_email_and_the_answer_never_says_who_has_an_account(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $known = $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status')->getSession()->get('status');
        $unknown = $this->post('/forgot-password', ['email' => 'nobody@miuegypt.edu.eg'])->getSession()->get('status');
        $this->assertSame($known, $unknown);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))->assertOk()->assertSee('Choose a new password');
        $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email, 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('brand-new-pass', $user->fresh()->password));
        $this->assertNotNull($user->fresh()->email_verified_at, 'Setting a password from the email confirms the address.');

        $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email, 'password' => 'another-pass', 'password_confirmation' => 'another-pass',
        ])->assertSessionHasErrors('email');
    }

    public function test_the_sign_in_page_links_to_password_reset(): void
    {
        $this->get('/sign-in')->assertOk()->assertSee(route('password.request'), false);
    }

    public function test_independent_registration_still_requires_an_approved_university_email(): void
    {
        $payload = [
            'name' => 'Omar Khaled',
            'email' => 'omar@gmail.com',
            'account_type' => 'independent',
            'password' => 'demo1234',
            'password_confirmation' => 'demo1234',
        ];

        $this->from('/sign-up')->post('/sign-up', $payload)
            ->assertRedirect('/sign-up')
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'omar@gmail.com']);
    }
}
