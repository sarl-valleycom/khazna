<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Auth\LoginCode;
use App\Auth\PasswordResetLinkResponse;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest as FortifyLoginRequest;
use Laravel\Fortify\LoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The login form takes the 4-digit login code as well as the password.
        $this->app->bind(FortifyLoginRequest::class, LoginRequest::class);

        // "Forgot your password?" answers the same for every email, known or not.
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Log in with the 4-digit code on its own, or with email and password.
     * Deactivated accounts are refused with a plain English message rather
     * than a generic failure.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $usesCode = $request->filled('code');

            if ($usesCode) {
                $user = app(LoginCode::class)->attempt((string) $request->input('code'), (string) $request->ip());

                if ($user === null) {
                    // Say it under the code field, where the person is looking,
                    // doing what Fortify's own failure handling would do.
                    app(LoginRateLimiter::class)->increment($request);
                    event(new Failed('web', null, [Fortify::username() => '']));

                    throw ValidationException::withMessages([
                        'code' => __('That code is not right.'),
                    ]);
                }
            } else {
                $user = User::query()
                    ->where('email', $request->input(Fortify::username()))
                    ->first();

                if ($user === null) {
                    // Spend the same time as a real check so response time does
                    // not reveal which emails have accounts.
                    Hash::check((string) $request->input('password'), $this->dummyHash());

                    return null;
                }

                if (! Hash::check((string) $request->input('password'), $user->password)) {
                    return null;
                }
            }

            // Only reveal the reason after the password or code is proven, so
            // the message cannot be used to discover which accounts exist.
            if (! $user->isActive()) {
                // Throwing skips Fortify's own failed-login handling, so do the
                // two things it would have done: count the attempt against the
                // login limiter and fire the Failed event.
                app(LoginRateLimiter::class)->increment($request);
                event(new Failed('web', $user, [
                    Fortify::username() => $request->input(Fortify::username()),
                ]));

                throw ValidationException::withMessages([
                    $usesCode ? 'code' : Fortify::username() => __('khazna.errors.inactive_user'),
                ]);
            }

            if (! $usesCode && Hash::needsRehash($user->password)) {
                $user->forceFill(['password' => Hash::make((string) $request->input('password'))])->save();
            }

            return $user;
        });
    }

    /**
     * A hash made with the app's current hasher settings, created once and
     * cached, used only to keep unknown-email logins as slow as real ones.
     */
    private function dummyHash(): string
    {
        return Cache::rememberForever(
            'auth.dummy-password-hash',
            fn (): string => Hash::make(Str::random(40)),
        );
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            // A code login has no email: its tries are limited per address
            // here, and more tightly by App\Auth\LoginCode.
            if ($request->filled('code') && ! $request->filled(Fortify::username())) {
                return Limit::perMinute(10)->by('code|'.$request->ip());
            }

            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });
    }
}
