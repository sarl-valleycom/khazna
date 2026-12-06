<?php

namespace Tests\Feature\Auth;

use App\Auth\LoginCode;
use App\Models\User;
use App\Support\ShortCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LoginCodeTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{User, string} */
    private function userWithCode(?User $user = null): array
    {
        $user ??= User::factory()->create();
        $code = app(LoginCode::class)->generate($user);

        return [$user->refresh(), $code];
    }

    private function loginWithCode(string $code, string $ip = '127.0.0.1'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post(route('login.store'), ['code' => $code]);
    }

    /** A 4-digit code nobody has. */
    private function wrongCode(): string
    {
        $taken = User::query()->whereNotNull('login_code_hash')->pluck('login_code_hash')->all();

        foreach (range(1000, 9999) as $n) {
            if (! in_array(hash_hmac('sha256', (string) $n, (string) config('app.key')), $taken, true)) {
                return (string) $n;
            }
        }

        $this->fail('No free code.');
    }

    public function test_users_can_log_in_with_just_their_code()
    {
        [$user, $code] = $this->userWithCode();

        $response = $this->loginWithCode($code);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('home', absolute: false));
    }

    public function test_each_code_logs_in_its_own_user()
    {
        [$first, $firstCode] = $this->userWithCode();
        [$second, $secondCode] = $this->userWithCode();

        $this->assertNotSame($firstCode, $secondCode);

        $this->loginWithCode($secondCode);
        $this->assertAuthenticatedAs($second);
    }

    public function test_made_codes_are_four_digits_different_and_not_easy()
    {
        $codes = [];

        foreach (range(1, 40) as $i) {
            [, $code] = $this->userWithCode();
            $this->assertMatchesRegularExpression('/^\d{4}$/', $code);
            $this->assertFalse(ShortCode::isTooEasy($code));
            $codes[] = $code;
        }

        $this->assertCount(40, array_unique($codes));
    }

    public function test_the_code_is_not_stored_in_plain_text()
    {
        [$user, $code] = $this->userWithCode();

        $this->assertNotNull($user->login_code_hash);
        $this->assertStringNotContainsString($code, $user->login_code_hash);
        $this->assertArrayNotHasKey('login_code_hash', $user->toArray());
    }

    public function test_a_wrong_code_does_not_log_in()
    {
        $this->userWithCode();

        $this->loginWithCode($this->wrongCode())
            ->assertSessionHasErrors(['code' => 'That code is not right.']);

        $this->assertGuest();
    }

    public function test_password_login_still_works()
    {
        [$user] = $this->userWithCode();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_deactivated_user_cannot_log_in_with_their_code()
    {
        [, $code] = $this->userWithCode(User::factory()->inactive()->create());

        $this->loginWithCode($code)
            ->assertSessionHasErrors(['code' => __('khazna.errors.inactive_user')]);

        $this->assertGuest();
    }

    public function test_users_with_two_factor_still_get_the_challenge_after_the_code()
    {
        [$user, $code] = $this->userWithCode(User::factory()->withTwoFactor()->create());

        $response = $this->loginWithCode($code);

        $response->assertRedirect(route('two-factor.login'));
        $response->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }

    public function test_an_empty_login_is_refused()
    {
        $this->post(route('login.store'), [])
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
    }

    public function test_wrong_codes_from_one_address_are_paused()
    {
        [$user, $code] = $this->userWithCode();
        $wrong = $this->wrongCode();

        foreach (range(1, LoginCode::FAILS_PER_MINUTE) as $i) {
            $this->loginWithCode($wrong)->assertSessionHasErrors(['code' => 'That code is not right.']);
        }

        // Even the right code is refused from that address for now...
        $this->loginWithCode($code)->assertSessionHasErrors('code');
        $this->assertGuest();

        // ...while another address can still log in.
        $this->loginWithCode($code, '10.0.0.2');
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_codes_from_everywhere_pause_code_login_for_everyone()
    {
        [, $code] = $this->userWithCode();
        $wrong = $this->wrongCode();

        // Spread over many addresses, so no single address hits its own limit.
        foreach (range(1, LoginCode::FAILS_PER_HOUR_ALL) as $i) {
            $this->loginWithCode($wrong, '10.1.'.intdiv($i, 250).'.'.($i % 250));
        }

        $this->loginWithCode($code, '10.9.9.9')
            ->assertSessionHasErrors(['code' => 'Code login is paused for a while after too many wrong codes. Log in with your email and password.']);
        $this->assertGuest();
    }

    public function test_right_codes_do_not_count_toward_the_limits()
    {
        [$user, $code] = $this->userWithCode();

        foreach (range(1, LoginCode::FAILS_PER_MINUTE + 2) as $i) {
            $this->loginWithCode($code);
            $this->assertAuthenticatedAs($user);
            $this->post(route('logout'));
            // Fortify's own per-address limit counts every request; leave it out here.
            RateLimiter::clear(md5('login'.'code|127.0.0.1'));
        }

        $this->assertSame(0, RateLimiter::attempts('login-code-fail-minute:127.0.0.1'));
        $this->assertSame(0, RateLimiter::attempts('login-code-fail-hour-all'));
    }

    public function test_users_can_make_their_code_and_see_it_once()
    {
        $user = User::factory()->create();
        $session = ['auth.password_confirmed_at' => time()];

        $response = $this->actingAs($user)
            ->withSession($session)
            ->from(route('security.edit'))
            ->post(route('login-code.store'));

        $response->assertRedirect(route('security.edit'));
        $code = session('newLoginCode');
        $this->assertMatchesRegularExpression('/^\d{4}$/', $code);
        $this->assertTrue($user->refresh()->hasLoginCode());

        $this->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('loginCode.enabled', true)
                ->where('loginCode.newCode', $code));

        // The next visit no longer shows it.
        $this->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('loginCode.newCode', null));

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => $user->getMorphClass(),
            'subject_id' => $user->id,
            'event' => 'security_changed',
        ]);
    }

    public function test_a_new_code_replaces_the_old_one()
    {
        [$user, $old] = $this->userWithCode();

        $new = app(LoginCode::class)->generate($user);

        $this->assertNotSame($old, $new);

        $this->loginWithCode($old)->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->loginWithCode($new);
        $this->assertAuthenticatedAs($user);
    }

    public function test_making_a_code_needs_a_recent_password_confirmation()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('login-code.store'))
            ->assertRedirect(route('password.confirm'));

        $this->assertFalse($user->refresh()->hasLoginCode());
    }

    public function test_users_can_remove_their_code()
    {
        [$user, $code] = $this->userWithCode();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('login-code.destroy'))
            ->assertSessionHasNoErrors();

        $this->assertFalse($user->refresh()->hasLoginCode());

        auth()->logout();
        $this->loginWithCode($code)->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_easy_codes_are_recognised()
    {
        foreach (['0000', '7777', '1234', '6789', '9876', '3210'] as $easy) {
            $this->assertTrue(ShortCode::isTooEasy($easy), $easy);
        }

        foreach (['4831', '1243', '2468', '1122'] as $fine) {
            $this->assertFalse(ShortCode::isTooEasy($fine), $fine);
        }
    }
}
