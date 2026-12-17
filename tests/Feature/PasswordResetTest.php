<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function staff(array $overrides = []): User
    {
        return User::factory()->create($overrides + [
            'role' => User::ROLE_CLAIMS_STAFF,
            'is_active' => true,
            'password' => 'old-password-123',
        ]);
    }

    public function test_the_login_page_links_to_forgot_password(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Forgot your password?')
            ->assertSee(route('password.request'), false);
    }

    public function test_the_forgot_password_page_loads_for_guests(): void
    {
        $this->get(route('password.request'))->assertOk()->assertSee('Send reset link');
    }

    public function test_a_signed_in_user_is_redirected_away_from_forgot_password(): void
    {
        $this->actingAs($this->staff())->get(route('password.request'))->assertRedirect();
    }

    public function test_an_active_user_is_sent_a_reset_link(): void
    {
        Notification::fake();
        $user = $this->staff();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_the_response_is_identical_for_an_unknown_email_and_no_mail_is_sent(): void
    {
        Notification::fake();
        $known = $this->staff();

        $knownResponse = $this->post(route('password.email'), ['email' => $known->email]);
        $unknownResponse = $this->post(route('password.email'), ['email' => 'nobody@example.test']);

        $this->assertSame(
            $knownResponse->getSession()->get('status'),
            $unknownResponse->getSession()->get('status')
        );
        $unknownResponse->assertSessionHasNoErrors();
        Notification::assertSentToTimes($known, ResetPassword::class, 1);
        Notification::assertCount(1);
    }

    public function test_an_inactive_user_is_not_sent_a_reset_link(): void
    {
        Notification::fake();
        $user = $this->staff(['is_active' => false]);

        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');

        Notification::assertNothingSent();
    }

    public function test_the_email_field_is_validated(): void
    {
        $this->post(route('password.email'), ['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->post(route('password.email'), [])->assertSessionHasErrors('email');
    }

    public function test_the_reset_page_loads_with_a_token(): void
    {
        $this->get(route('password.reset', ['token' => 'abc', 'email' => 'a@example.test']))
            ->assertOk()
            ->assertSee('Reset password');
    }

    public function test_a_valid_token_resets_the_password(): void
    {
        $user = $this->staff();
        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass-1',
            'password_confirmation' => 'brand-new-pass-1',
        ])->assertRedirect(route('login'))->assertSessionHas('status');

        $this->assertTrue(Hash::check('brand-new-pass-1', $user->fresh()->password));
        $this->assertFalse(Hash::check('old-password-123', $user->fresh()->password));
    }

    public function test_the_user_can_log_in_with_the_new_password_after_a_reset(): void
    {
        $user = $this->staff();
        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass-1',
            'password_confirmation' => 'brand-new-pass-1',
        ]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'brand-new-pass-1'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_token_can_only_be_used_once(): void
    {
        $user = $this->staff();
        $token = Password::createToken($user);
        $payload = [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass-1',
            'password_confirmation' => 'brand-new-pass-1',
        ];

        $this->post(route('password.update'), $payload)->assertRedirect(route('login'));

        $this->post(route('password.update'), ['password' => 'another-pass-22', 'password_confirmation' => 'another-pass-22'] + $payload)
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('brand-new-pass-1', $user->fresh()->password));
    }

    public function test_an_invalid_token_is_rejected_and_the_password_is_unchanged(): void
    {
        $user = $this->staff();

        $this->post(route('password.update'), [
            'token' => 'not-a-real-token',
            'email' => $user->email,
            'password' => 'brand-new-pass-1',
            'password_confirmation' => 'brand-new-pass-1',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('old-password-123', $user->fresh()->password));
    }

    public function test_an_expired_token_is_rejected(): void
    {
        $user = $this->staff();
        $token = Password::createToken($user);

        $this->travel(61)->minutes(); // config/auth.php: expire => 60

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass-1',
            'password_confirmation' => 'brand-new-pass-1',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('old-password-123', $user->fresh()->password));
    }

    public function test_a_token_for_one_user_cannot_reset_another_users_password(): void
    {
        $alice = $this->staff();
        $bob = $this->staff();
        $aliceToken = Password::createToken($alice);

        $this->post(route('password.update'), [
            'token' => $aliceToken,
            'email' => $bob->email,
            'password' => 'brand-new-pass-1',
            'password_confirmation' => 'brand-new-pass-1',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('old-password-123', $bob->fresh()->password));
    }

    public function test_an_inactive_user_cannot_reset_even_with_a_valid_token(): void
    {
        $user = $this->staff(['is_active' => false]);
        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass-1',
            'password_confirmation' => 'brand-new-pass-1',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('old-password-123', $user->fresh()->password));
    }

    public function test_the_new_password_must_be_confirmed_and_at_least_eight_characters(): void
    {
        $user = $this->staff();
        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass-1',
            'password_confirmation' => 'different-pass-9',
        ])->assertSessionHasErrors('password');

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('old-password-123', $user->fresh()->password));
    }

    public function test_a_successful_reset_is_written_to_the_activity_log(): void
    {
        $user = $this->staff();
        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass-1',
            'password_confirmation' => 'brand-new-pass-1',
        ]);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'auth',
            'description' => 'Reset password via email link',
            'causer_id' => $user->id,
        ]);
    }
}
