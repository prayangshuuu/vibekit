<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\OauthIdentity;
use App\Models\User;
use App\Support\Api\ApiException;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\GithubProvider;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class OAuthService
{
    public const PROVIDERS = ['google', 'github'];

    public function __construct(
        private readonly RuntimeSettingsService $settings,
        private readonly AuditService $audit,
        private readonly PendingLoginService $pendingLogin,
        private readonly SudoService $sudo,
    ) {}

    public function assertEnabled(string $provider): void
    {
        if (! in_array($provider, self::PROVIDERS, true)) {
            throw new NotFoundHttpException;
        }

        if (! $this->isEnabled($provider)) {
            throw new ApiException(403, 'feature_disabled', 'This OAuth provider is currently disabled.');
        }
    }

    public function isEnabled(string $provider): bool
    {
        return $this->settings->flag('flag_oauth_enabled') && $this->settings->flag("oauth_{$provider}_enabled");
    }

    /**
     * @return list<string>
     */
    public function enabledProviders(): array
    {
        return array_values(array_filter(self::PROVIDERS, $this->isEnabled(...)));
    }

    /**
     * Providers to show in security settings. A linked one stays listed while disabled, so it can be unlinked.
     *
     * @return list<array{key: string, enabled: bool, linked: bool}>
     */
    public function connectionsFor(User $user): array
    {
        $linked = $user->oauthIdentities()->pluck('provider_key')->all();
        $connections = [];

        foreach (self::PROVIDERS as $provider) {
            $connection = [
                'key' => $provider,
                'enabled' => $this->isEnabled($provider),
                'linked' => in_array($provider, $linked, true),
            ];

            if ($connection['enabled'] || $connection['linked']) {
                $connections[] = $connection;
            }
        }

        return $connections;
    }

    public function redirect(Request $request, string $provider, string $intent = 'login'): RedirectResponse
    {
        $this->assertEnabled($provider);

        $request->session()->put('oauth.intent', $intent);
        $request->session()->put('oauth.provider', $provider);
        if ($intent === 'link' && $request->user() instanceof User) {
            $request->session()->put('oauth.link_user_id', $request->user()->id);
        } else {
            $request->session()->forget('oauth.link_user_id');
        }

        /** @var AbstractProvider $driver */
        $driver = $this->driver($provider);

        return $driver->enablePKCE()->redirect();
    }

    public function handleCallback(Request $request, string $provider): RedirectResponse
    {
        $this->assertEnabled($provider);

        $expectedProvider = $request->session()->pull('oauth.provider');
        $intent = (string) $request->session()->pull('oauth.intent', 'login');
        $linkUserId = $request->session()->pull('oauth.link_user_id');

        // Signed-in users cannot open /login, so an error sent there would never be seen.
        $errorPage = $request->user() instanceof User ? '/security/mfa' : '/login';

        if ($expectedProvider !== $provider) {
            return redirect($errorPage)->withErrors(['oauth' => 'Invalid OAuth state.']);
        }

        if ($request->query('error') !== null) {
            return redirect($errorPage)->withErrors(['oauth' => ucfirst($provider).' sign-in was cancelled.']);
        }

        try {
            /** @var AbstractProvider $driver */
            $driver = $this->driver($provider);
            /** @var SocialiteUser $providerUser */
            $providerUser = $driver->enablePKCE()->user();
        } catch (InvalidStateException) {
            return redirect($errorPage)->withErrors(['oauth' => 'Invalid or expired OAuth state.']);
        } catch (GuzzleException $e) {
            report($e);

            return redirect($errorPage)->withErrors(['oauth' => 'Could not reach '.ucfirst($provider).'. Please try again.']);
        }

        $subject = (string) $providerUser->getId();
        $email = $providerUser->getEmail();
        if ($subject === '' || ! is_string($email) || trim($email) === '' || ! $this->isEmailVerified($provider, $providerUser)) {
            return redirect($errorPage)->withErrors(['oauth' => 'A verified email address from the provider is required.']);
        }

        $normalizedEmail = User::normalizeEmail($email);

        if ($intent === 'link') {
            return $this->handleExplicitLink($request, $provider, $subject, $linkUserId);
        }

        $existingIdentity = OauthIdentity::query()
            ->with('user')
            ->where('provider_key', $provider)
            ->where('provider_subject', $subject)
            ->first();

        if ($existingIdentity instanceof OauthIdentity && $existingIdentity->user instanceof User) {
            if (! $existingIdentity->user->isActive()) {
                return redirect('/login')->withErrors(['oauth' => 'This account is unavailable.']);
            }

            return $this->pendingLogin->completeOrChallenge($request, $existingIdentity->user, "oauth_{$provider}");
        }

        // Never link an existing account by email alone (ADR 002)
        if (User::query()->where('email_normalized', $normalizedEmail)->exists()) {
            return redirect('/login')->withErrors([
                'oauth' => 'An account with this email already exists. Sign in and link this provider from security settings.',
            ]);
        }

        if (! $this->settings->flag('flag_registrations_enabled')) {
            return redirect('/login')->withErrors(['oauth' => 'New registrations are currently disabled.']);
        }

        $user = DB::transaction(function () use ($provider, $subject, $normalizedEmail, $providerUser): User {
            $newUser = User::query()->create([
                'name' => trim((string) ($providerUser->getName() ?: $providerUser->getNickname() ?: 'User')),
                'email' => $normalizedEmail,
                'email_normalized' => $normalizedEmail,
                'password' => null,
                'role' => UserRole::User->value,
                'status' => 'active',
                'auth_revision' => 0,
            ]);
            $newUser->markEmailAsVerified();

            OauthIdentity::query()->create([
                'user_id' => $newUser->id,
                'provider_key' => $provider,
                'provider_subject' => $subject,
                'linked_at' => now(),
            ]);

            $this->audit->record(
                action: 'oauth.registered',
                outcome: 'success',
                actor: $newUser,
                subjectType: 'user',
                subjectId: (string) $newUser->id,
                metadata: ['provider' => $provider],
            );

            return $newUser;
        });

        event(new Registered($user));

        return $this->pendingLogin->completeOrChallenge($request, $user, "oauth_{$provider}");
    }

    public function unlink(User $user, string $provider): void
    {
        if (! in_array($provider, self::PROVIDERS, true)) {
            throw new NotFoundHttpException;
        }

        $identity = OauthIdentity::query()
            ->where('user_id', $user->id)
            ->where('provider_key', $provider)
            ->first();

        if (! $identity instanceof OauthIdentity) {
            throw new ApiException(404, 'not_found', 'OAuth identity not found.');
        }

        $hasPassword = is_string($user->password) && $user->password !== '';
        $hasPasskeys = $user->passkeys()->exists();
        $hasOtherOauth = $user->oauthIdentities()->where('provider_key', '!=', $provider)->exists();

        if (! $hasPassword && ! $hasPasskeys && ! $hasOtherOauth) {
            throw new ApiException(409, 'state_conflict', 'Cannot unlink the last usable primary credential.');
        }

        $identity->delete();

        $this->audit->record(
            action: 'oauth.unlinked',
            outcome: 'success',
            actor: $user,
            subjectType: 'user',
            subjectId: (string) $user->id,
            metadata: ['provider' => $provider],
        );
    }

    private function handleExplicitLink(Request $request, string $provider, string $subject, mixed $linkUserId): RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User || (int) $linkUserId !== $user->id || ! $this->sudo->isActive($request)) {
            return redirect($user instanceof User ? '/security/mfa' : '/login')
                ->withErrors(['oauth' => 'Confirm your identity again, then link the provider.']);
        }

        $conflict = OauthIdentity::query()
            ->where('provider_key', $provider)
            ->where('provider_subject', $subject)
            ->where('user_id', '!=', $user->id)
            ->exists();

        if ($conflict) {
            return redirect('/security/mfa')->withErrors(['oauth' => 'This provider account is already linked to another user.']);
        }

        OauthIdentity::query()->updateOrCreate(
            ['user_id' => $user->id, 'provider_key' => $provider],
            ['provider_subject' => $subject, 'linked_at' => now()],
        );

        $this->audit->record(
            action: 'oauth.linked',
            outcome: 'success',
            actor: $user,
            subjectType: 'user',
            subjectId: (string) $user->id,
            metadata: ['provider' => $provider],
        );

        return redirect('/security/mfa')->with('success', ucfirst($provider).' account linked.');
    }

    private function driver(string $provider): Provider
    {
        /** @var array<string, class-string<Provider>> $providers */
        $providers = config('vibekit.oauth.providers', [
            'google' => GoogleProvider::class,
            'github' => GithubProvider::class,
        ]);

        $providerClass = $providers[$provider] ?? throw new NotFoundHttpException;

        return Socialite::buildProvider($providerClass, [
            'client_id' => (string) $this->settings->get("oauth_{$provider}_client_id"),
            'client_secret' => (string) $this->settings->get("oauth_{$provider}_client_secret"),
            'redirect' => url("/oauth/{$provider}/callback"),
        ]);
    }

    private function isEmailVerified(string $provider, SocialiteUser $user): bool
    {
        $raw = $user->user;

        if ($provider === 'google') {
            return ($raw['email_verified'] ?? false) === true;
        }

        // GitHub has no email_verified field. With the user:email scope, Socialite only
        // returns the address GitHub lists as both primary and verified, or null.
        return $provider === 'github' && is_string($user->getEmail()) && $user->getEmail() !== '';
    }
}
