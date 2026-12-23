<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\RedirectIfTotpEnrolled;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Enums\Module;
use App\Http\Controllers\Auth\DemoLoginController;
use App\Http\Responses\ParityPasswordResetLinkResponse;
use App\Models\User;
use App\Services\LoginLockoutService;
use App\Services\OAuthService;
use App\Services\SessionMetadataService;
use App\Services\SignInEventService;
use App\Services\TurnstileService;
use App\Support\PublicDemo;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(
            SuccessfulPasswordResetLinkRequestResponse::class,
            ParityPasswordResetLinkResponse::class,
        );

        $this->app->singleton(
            FailedPasswordResetLinkRequestResponse::class,
            ParityPasswordResetLinkResponse::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        Fortify::loginView(fn () => Inertia::render('auth/login', [
            'canResetPassword' => true,
            'status' => session('status'),
            'turnstileSiteKey' => app(TurnstileService::class)->siteKey(),
            'demoLoginEnabled' => DemoLoginController::isEnabled(),
            'demoAdminReadOnly' => PublicDemo::isEnabled(),
            'oauthProviders' => app(OAuthService::class)->enabledProviders(),
        ]));

        Fortify::registerView(function (): Response {
            abort_unless(Module::Registrations->isOn(), 404);

            return Inertia::render('auth/register', [
                'turnstileSiteKey' => app(TurnstileService::class)->siteKey(),
                'oauthProviders' => app(OAuthService::class)->enabledProviders(),
            ]);
        });

        Fortify::requestPasswordResetLinkView(fn () => Inertia::render('auth/forgot-password', [
            'status' => session('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => (string) $request->query('email', ''),
            'token' => (string) $request->route('token'),
        ]));

        Fortify::verifyEmailView(fn () => Inertia::render('auth/verify-email', [
            'status' => session('status'),
        ]));

        Fortify::authenticateUsing(function (Request $request): ?User {
            app(TurnstileService::class)->verifyIfEnabled($request, 'login');

            $normalizedEmail = User::normalizeEmail((string) $request->input('email', ''));
            $lockout = app(LoginLockoutService::class);
            $signInEvents = app(SignInEventService::class);

            $lockout->ensureNotLocked($request, $normalizedEmail);

            $user = User::query()->where('email_normalized', $normalizedEmail)->first();

            if (! $user instanceof User || ! is_string($user->password) || $user->password === '' || ! $user->isActive()) {
                $locked = $lockout->recordFailure($request, $normalizedEmail);
                $signInEvents->record($request, $user, 'password', $locked ? 'locked' : 'failed', 'invalid_credentials');

                return null;
            }

            if (! Hash::check((string) $request->input('password', ''), $user->password)) {
                $locked = $lockout->recordFailure($request, $normalizedEmail);
                $signInEvents->record($request, $user, 'password', $locked ? 'locked' : 'failed', 'invalid_credentials');

                return null;
            }

            $lockout->clear($request, $normalizedEmail);
            $signInEvents->record($request, $user, 'password', 'succeeded');

            return $user;
        });

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User && request()->hasSession()) {
                app(SessionMetadataService::class)->recordLogin(request(), $event->user, 'password');
            }
        });

        Event::listen(Registered::class, function (Registered $event): void {
            if ($event->user instanceof User && request()->hasSession()) {
                app(SessionMetadataService::class)->recordLogin(request(), $event->user, 'password');
            }
        });

        Fortify::authenticateThrough(function (): array {
            return array_filter([
                config('fortify.limiters.login') ? EnsureLoginIsNotThrottled::class : null,
                RedirectIfTotpEnrolled::class,
                AttemptToAuthenticate::class,
                PrepareAuthenticatedSession::class,
            ]);
        });

        RateLimiter::for('login', function (Request $request): Limit {
            return Limit::perMinute(5)->by(app(LoginRateLimiter::class)->throttleKeyFor($request));
        });

        RateLimiter::for('auth-forms', function (Request $request): Limit {
            return $request->isMethod('POST') && $request->is('register', 'forgot-password', 'reset-password')
                ? Limit::perMinute(10)->by($request->path().'|'.$request->ip())
                : Limit::none();
        });
    }
}
