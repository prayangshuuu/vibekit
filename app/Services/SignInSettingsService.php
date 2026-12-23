<?php

namespace App\Services;

use App\Models\User;
use App\Support\Api\ApiException;

/**
 * Turns Turnstile and the social sign-in providers on and off, together with the keys they need.
 */
class SignInSettingsService
{
    /** @var array<string, array{flag: string, id: string, secret: string}> */
    private const KEYS = [
        'turnstile' => ['flag' => 'flag_turnstile_enabled', 'id' => 'turnstile_site_key', 'secret' => 'turnstile_secret_key'],
        'google' => ['flag' => 'oauth_google_enabled', 'id' => 'oauth_google_client_id', 'secret' => 'oauth_google_client_secret'],
        'github' => ['flag' => 'oauth_github_enabled', 'id' => 'oauth_github_client_id', 'secret' => 'oauth_github_client_secret'],
    ];

    public function __construct(
        private readonly RuntimeSettingsService $settings,
        private readonly OAuthService $oauth,
        private readonly TurnstileService $turnstile,
    ) {}

    /**
     * @return array{enabled: bool, id: string, has_secret: bool}
     */
    public function current(string $feature): array
    {
        $keys = self::KEYS[$feature];

        return [
            'enabled' => $feature === 'turnstile' ? $this->settings->flag($keys['flag']) : $this->oauth->isEnabled($feature),
            'id' => (string) $this->settings->get($keys['id']),
            'has_secret' => (string) $this->settings->get($keys['secret']) !== '',
        ];
    }

    /**
     * The caller must have confirmed the admin's identity. An empty secret keeps the saved one.
     */
    public function save(User $admin, string $feature, bool $enabled, string $id, string $secret, string $reason): void
    {
        $keys = self::KEYS[$feature];
        $id = trim($id);
        $secret = trim($secret);
        $newSecret = $secret !== '' ? $secret : (string) $this->settings->get($keys['secret']);

        // Checked before the first write, so a rejected change leaves nothing half saved.
        if ($enabled && ($id === '' || $newSecret === '')) {
            throw new ApiException(422, 'sign_in_keys_missing', 'Enter both keys before switching this on.');
        }

        if ($enabled && $feature === 'turnstile') {
            $this->turnstile->assertSecretWorks($newSecret);
        }

        $write = function (string $key, mixed $value) use ($admin, $reason): void {
            if ($this->settings->get($key) !== $value) {
                $this->settings->set($key, $value, $admin, $reason, sudoConfirmed: true);
            }
        };

        if (! $enabled) {
            $write($keys['flag'], false);
        }

        $write($keys['id'], $id === '' ? null : $id);
        $write($keys['secret'], $newSecret === '' ? null : $newSecret);

        if ($enabled) {
            $write($keys['flag'], true);
        }

        if ($feature !== 'turnstile') {
            $this->syncOauthSwitch($feature, $enabled, $write);
        }
    }

    /**
     * Social sign-in also has one switch for all providers. Admins only see the providers, so keep it in step.
     *
     * @param  callable(string, mixed): void  $write
     */
    private function syncOauthSwitch(string $provider, bool $enabled, callable $write): void
    {
        $others = array_diff(OAuthService::PROVIDERS, [$provider]);

        if ($enabled && ! $this->settings->flag('flag_oauth_enabled')) {
            // The others were off because of the shared switch. They must not come on as a side effect.
            foreach ($others as $other) {
                $write(self::KEYS[$other]['flag'], false);
            }
            $write('flag_oauth_enabled', true);
        }

        if (! $enabled && array_filter($others, $this->oauth->isEnabled(...)) === []) {
            $write('flag_oauth_enabled', false);
        }
    }
}
