<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Upload;
use App\Models\User;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class RuntimeSettingsService
{
    private const CACHE_KEY_SNAPSHOT = 'vibekit.runtime_settings.encrypted_snapshot';

    /** Earlier releases cached decrypted secrets here, with no expiry. */
    private const LEGACY_CACHE_KEY_SNAPSHOT = 'vibekit.runtime_settings.snapshot';

    private const CACHE_KEY_REVISION = 'vibekit.runtime_settings.revision';

    /**
     * Explicit allowlist of runtime-editable settings.
     *
     * @var array<string, array{type: string, secret: bool, sensitive: bool, default_config: ?string, default: mixed}>
     */
    public const SCHEMA = [
        // Six core feature flags
        'flag_registrations_enabled' => ['type' => 'bool', 'secret' => false, 'sensitive' => true, 'default_config' => null, 'default' => true],
        'flag_tickets_enabled' => ['type' => 'bool', 'secret' => false, 'sensitive' => true, 'default_config' => null, 'default' => true],
        'flag_oauth_enabled' => ['type' => 'bool', 'secret' => false, 'sensitive' => true, 'default_config' => null, 'default' => false],
        'flag_referrals_enabled' => ['type' => 'bool', 'secret' => false, 'sensitive' => true, 'default_config' => null, 'default' => false],
        'flag_ai_enabled' => ['type' => 'bool', 'secret' => false, 'sensitive' => true, 'default_config' => null, 'default' => false],
        'flag_maintenance_mode' => ['type' => 'bool', 'secret' => false, 'sensitive' => true, 'default_config' => null, 'default' => false],

        // Turnstile flag & credentials
        'flag_turnstile_enabled' => ['type' => 'bool', 'secret' => false, 'sensitive' => true, 'default_config' => null, 'default' => false],
        'turnstile_site_key' => ['type' => 'nullable_string', 'secret' => false, 'sensitive' => true, 'default_config' => 'services.turnstile.site_key', 'default' => null],
        'turnstile_secret_key' => ['type' => 'nullable_string', 'secret' => true, 'sensitive' => true, 'default_config' => 'services.turnstile.secret_key', 'default' => null],

        // Provider secret
        'gemini_api_key' => ['type' => 'nullable_string', 'secret' => true, 'sensitive' => true, 'default_config' => 'services.gemini.api_key', 'default' => null],

        // OAuth providers (Google & GitHub)
        'oauth_google_enabled' => ['type' => 'bool', 'secret' => false, 'sensitive' => true, 'default_config' => null, 'default' => false],
        'oauth_google_client_id' => ['type' => 'nullable_string', 'secret' => false, 'sensitive' => true, 'default_config' => 'services.google.client_id', 'default' => null],
        'oauth_google_client_secret' => ['type' => 'nullable_string', 'secret' => true, 'sensitive' => true, 'default_config' => 'services.google.client_secret', 'default' => null],
        'oauth_github_enabled' => ['type' => 'bool', 'secret' => false, 'sensitive' => true, 'default_config' => null, 'default' => false],
        'oauth_github_client_id' => ['type' => 'nullable_string', 'secret' => false, 'sensitive' => true, 'default_config' => 'services.github.client_id', 'default' => null],
        'oauth_github_client_secret' => ['type' => 'nullable_string', 'secret' => true, 'sensitive' => true, 'default_config' => 'services.github.client_secret', 'default' => null],

        // Announcement
        'announcement_message' => ['type' => 'nullable_string', 'secret' => false, 'sensitive' => false, 'default_config' => 'vibekit.demo.announcement', 'default' => null],
        'announcement_level' => ['type' => 'enum:info,warning', 'secret' => false, 'sensitive' => false, 'default_config' => null, 'default' => 'info'],

        // Branding overrides (DB -> config/ENV precedence)
        'branding_name' => ['type' => 'string', 'secret' => false, 'sensitive' => false, 'default_config' => 'vibekit.branding.name', 'default' => 'vibekit'],
        'branding_tagline' => ['type' => 'string', 'secret' => false, 'sensitive' => false, 'default_config' => 'vibekit.branding.tagline', 'default' => 'Production-ready Laravel 12 starter'],
        'branding_primary_color' => ['type' => 'color', 'secret' => false, 'sensitive' => false, 'default_config' => 'vibekit.branding.theme.primary_color', 'default' => '#18181b'],
        'branding_accent_color' => ['type' => 'color', 'secret' => false, 'sensitive' => false, 'default_config' => 'vibekit.branding.theme.accent_color', 'default' => '#2563eb'],
        'branding_light_upload_id' => ['type' => 'nullable_int', 'secret' => false, 'sensitive' => false, 'default_config' => null, 'default' => null],
        'branding_dark_upload_id' => ['type' => 'nullable_int', 'secret' => false, 'sensitive' => false, 'default_config' => null, 'default' => null],
        'branding_favicon_upload_id' => ['type' => 'nullable_int', 'secret' => false, 'sensitive' => false, 'default_config' => null, 'default' => null],
    ];

    private ?int $loadedRevision = null;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $inMemoryValues = null;

    public function __construct(private readonly AuditService $audit) {}

    /**
     * Get a resolved setting value (DB override -> bootstrap config/ENV -> safe default).
     */
    public function get(string $key): mixed
    {
        if (! array_key_exists($key, self::SCHEMA)) {
            throw ValidationException::withMessages(['key' => ["Unknown setting key '{$key}'."]]);
        }

        $this->refreshIfStale();

        $spec = self::SCHEMA[$key];

        if ($this->inMemoryValues !== null && array_key_exists($key, $this->inMemoryValues)) {
            return $this->inMemoryValues[$key];
        }

        if ($spec['default_config'] !== null) {
            $configured = config($spec['default_config']);
            if ($configured !== null && $configured !== '') {
                return $configured;
            }
        }

        return $spec['default'];
    }

    public function flag(string $key): bool
    {
        return (bool) $this->get($key);
    }

    public function currentRevision(): int
    {
        if (! Schema::hasTable('settings_revisions')) {
            return 0;
        }

        if (DB::transactionLevel() === 0) {
            $cached = Cache::get(self::CACHE_KEY_REVISION);
            if (is_numeric($cached)) {
                return (int) $cached;
            }
        }

        $rev = (int) (DB::table('settings_revisions')->where('id', 1)->value('revision') ?? 0);

        if (DB::transactionLevel() === 0) {
            Cache::forever(self::CACHE_KEY_REVISION, $rev);
        }

        return $rev;
    }

    public function loadedRevision(): ?int
    {
        return $this->loadedRevision;
    }

    /**
     * Reload in-memory snapshot if a worker or process holds a stale revision.
     */
    public function refreshIfStale(): void
    {
        if (! Schema::hasTable('app_settings') || ! Schema::hasTable('settings_revisions')) {
            $this->inMemoryValues = [];
            $this->loadedRevision = 0;

            return;
        }

        $current = $this->currentRevision();

        if ($this->inMemoryValues !== null && $this->loadedRevision === $current) {
            return;
        }

        // Secrets are cached as ciphertext and only decrypted in memory, so the cache never holds a usable key.
        /** @var array<string, mixed> $values */
        $values = Cache::remember(self::CACHE_KEY_SNAPSHOT.'.'.$current, now()->addDay(), function () use ($current): array {
            for ($revision = 0; $revision <= $current; $revision++) {
                Cache::forget(self::LEGACY_CACHE_KEY_SNAPSHOT.'.'.$revision);
            }

            $values = [];
            foreach (AppSetting::query()->get() as $row) {
                if (! array_key_exists($row->key, self::SCHEMA)) {
                    continue;
                }

                $spec = self::SCHEMA[$row->key];
                if ($spec['secret']) {
                    $values[$row->key] = $row->value_ciphertext;
                } else {
                    $json = $row->value_jsonb;
                    $values[$row->key] = is_array($json) ? ($json['v'] ?? null) : null;
                }
            }

            return $values;
        });

        foreach ($values as $key => $value) {
            if (! self::SCHEMA[$key]['secret']) {
                continue;
            }

            try {
                $values[$key] = is_string($value) && $value !== '' ? Crypt::decryptString($value) : null;
            } catch (DecryptException) {
                // Fail closed on decryption error: omit secret value so dependent features deny.
                $values[$key] = null;
            }
        }

        $this->inMemoryValues = $values;
        $this->loadedRevision = $current;
    }

    /**
     * Mutate a single allowlisted setting transactionally with revision increment and audit.
     */
    public function set(
        string $key,
        mixed $value,
        ?User $actor = null,
        ?string $reason = null,
        bool $sudoConfirmed = false,
    ): int {
        if (! array_key_exists($key, self::SCHEMA)) {
            throw ValidationException::withMessages(['key' => ["Unknown setting key '{$key}'."]]);
        }

        $spec = self::SCHEMA[$key];

        if ($spec['sensitive'] && ! $sudoConfirmed) {
            throw new ApiException(403, 'sudo_required', 'Sudo confirmation is required to modify this setting.');
        }

        $normalized = $this->validateAndNormalize($key, $value, $spec['type']);
        $this->validateCombination($key, $normalized);

        $newRevision = DB::transaction(function () use ($key, $normalized, $spec, $actor, $reason): int {
            $nextRevision = $this->startRevision();

            if ($spec['secret']) {
                $ciphertext = is_string($normalized) && $normalized !== ''
                    ? Crypt::encryptString($normalized)
                    : null;

                AppSetting::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'value_jsonb' => null,
                        'value_ciphertext' => $ciphertext,
                        'key_version' => $ciphertext !== null ? 'app_key:v1' : null,
                        'updated_by' => $actor?->id,
                        'revision' => $nextRevision,
                    ],
                );
            } else {
                AppSetting::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'value_jsonb' => ['v' => $normalized],
                        'value_ciphertext' => null,
                        'key_version' => null,
                        'updated_by' => $actor?->id,
                        'revision' => $nextRevision,
                    ],
                );
            }

            $this->audit->record(
                action: 'settings.updated',
                outcome: 'success',
                actor: $actor,
                subjectType: 'app_setting',
                subjectId: $key,
                reason: $reason,
                metadata: [
                    'key' => $key,
                    'revision' => $nextRevision,
                    'is_secret' => $spec['secret'],
                    // Never log secret values or value diffs for secrets
                    'value' => $spec['secret'] ? '[REDACTED]' : $normalized,
                ],
            );

            return $nextRevision;
        });

        $this->useRevision($newRevision);

        return $newRevision;
    }

    /**
     * Change the stored rows directly, and make every process load them again.
     */
    public function replaceStored(Closure $change): void
    {
        $this->useRevision(DB::transaction(function () use ($change): int {
            $revision = $this->startRevision();
            $change();

            return $revision;
        }));
    }

    private function startRevision(): int
    {
        $revRow = DB::table('settings_revisions')->where('id', 1)->lockForUpdate()->first();
        $nextRevision = ($revRow !== null ? (int) $revRow->revision : 0) + 1;

        if ($revRow === null) {
            DB::table('settings_revisions')->insert([
                'id' => 1,
                'revision' => $nextRevision,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('settings_revisions')->where('id', 1)->update([
                'revision' => $nextRevision,
                'updated_at' => now(),
            ]);
        }

        return $nextRevision;
    }

    private function useRevision(int $revision): void
    {
        DB::afterCommit(function () use ($revision): void {
            Cache::forever(self::CACHE_KEY_REVISION, $revision);
            Cache::forget(self::CACHE_KEY_SNAPSHOT.'.'.$revision);
            $this->inMemoryValues = null;
            $this->loadedRevision = null;
        });
    }

    /**
     * Save only the values that changed, in the given order: put a switch after the keys it depends on.
     * The caller must have confirmed the admin's identity.
     *
     * @param  array<string, mixed>  $changes
     */
    public function update(array $changes, User $admin, string $reason): void
    {
        foreach ($changes as $key => $value) {
            if ($this->get($key) !== $value) {
                $this->set($key, $value, $admin, $reason, sudoConfirmed: true);
            }
        }
    }

    /**
     * Audited operator recovery for maintenance mode.
     */
    public function recoverMaintenance(?User $actor = null, string $reason = 'Operator maintenance recovery'): int
    {
        $revision = $this->set('flag_maintenance_mode', false, $actor, $reason, sudoConfirmed: true);

        $this->audit->record(
            action: 'settings.maintenance_recovered',
            outcome: 'success',
            actor: $actor,
            subjectType: 'app_setting',
            subjectId: 'flag_maintenance_mode',
            reason: $reason,
            metadata: ['revision' => $revision],
        );

        return $revision;
    }

    /**
     * Return all settings with secret values strictly masked as Configured/Missing.
     *
     * @return array<string, array{key: string, type: string, secret: bool, value: mixed, status: string}>
     */
    public function allForDisplay(): array
    {
        $this->refreshIfStale();
        $result = [];

        foreach (self::SCHEMA as $key => $spec) {
            $value = $this->get($key);
            $isConfigured = $value !== null && $value !== '';

            $result[$key] = [
                'key' => $key,
                'type' => $spec['type'],
                'secret' => $spec['secret'],
                'value' => $spec['secret'] ? null : $value,
                'status' => $isConfigured ? 'Configured' : 'Missing',
            ];
        }

        return $result;
    }

    private function validateAndNormalize(string $key, mixed $value, string $type): mixed
    {
        if ($type === 'bool') {
            if (! is_bool($value)) {
                throw ValidationException::withMessages([$key => ["{$key} must be a boolean."]]);
            }

            return $value;
        }

        if ($type === 'nullable_string') {
            if ($value === null || $value === '') {
                return null;
            }
            if (! is_string($value)) {
                throw ValidationException::withMessages([$key => ["{$key} must be a string."]]);
            }
            $sanitized = trim(strip_tags($value));

            return $sanitized === '' ? null : $sanitized;
        }

        if ($type === 'string') {
            if (! is_string($value) || trim(strip_tags($value)) === '') {
                throw ValidationException::withMessages([$key => ["{$key} must be a non-empty string."]]);
            }

            return trim(strip_tags($value));
        }

        if ($type === 'nullable_int') {
            if ($value === null || $value === '') {
                return null;
            }
            if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
                throw ValidationException::withMessages([$key => ["{$key} must be an integer."]]);
            }

            return (int) $value;
        }

        if ($type === 'color') {
            if (! is_string($value) || preg_match('/^#[0-9A-Fa-f]{6}$/', $value) !== 1) {
                throw ValidationException::withMessages([$key => ["{$key} must be a 6-digit hex color."]]);
            }

            return strtolower($value);
        }

        if (str_starts_with($type, 'enum:')) {
            $allowed = explode(',', substr($type, 5));
            if (! is_string($value) || ! in_array($value, $allowed, true)) {
                throw ValidationException::withMessages([$key => ["{$key} must be one of: ".implode(', ', $allowed).'.']]);
            }

            return $value;
        }

        return $value;
    }

    private function validateCombination(string $key, mixed $normalized): void
    {
        if ($key === 'flag_turnstile_enabled' && $normalized === true) {
            $siteKey = $this->get('turnstile_site_key');
            $secretKey = $this->get('turnstile_secret_key');

            if (! is_string($siteKey) || $siteKey === '' || ! is_string($secretKey) || $secretKey === '') {
                throw ValidationException::withMessages([
                    'flag_turnstile_enabled' => ['Turnstile requires both site key and secret key before enabling.'],
                ]);
            }
        }

        if ($key === 'flag_ai_enabled' && $normalized === true) {
            $apiKey = $this->get('gemini_api_key');

            if (! is_string($apiKey) || $apiKey === '') {
                throw ValidationException::withMessages([
                    'flag_ai_enabled' => ['AI features require a configured Gemini API key before enabling.'],
                ]);
            }
        }

        foreach (['google', 'github'] as $provider) {
            if ($key === "oauth_{$provider}_enabled" && $normalized === true) {
                $clientId = $this->get("oauth_{$provider}_client_id");
                $clientSecret = $this->get("oauth_{$provider}_client_secret");

                if (! is_string($clientId) || $clientId === '' || ! is_string($clientSecret) || $clientSecret === '') {
                    throw ValidationException::withMessages([
                        $key => [ucfirst($provider).' OAuth requires both client ID and client secret before enabling.'],
                    ]);
                }
            }
        }
        $brandingUploadMap = [
            'branding_light_upload_id' => 'branding_light',
            'branding_dark_upload_id' => 'branding_dark',
            'branding_favicon_upload_id' => 'branding_favicon',
        ];
        if (array_key_exists($key, $brandingUploadMap) && is_int($normalized)) {
            $upload = Upload::query()->find($normalized);
            if ($upload === null || $upload->purpose !== $brandingUploadMap[$key] || $upload->status !== 'ready') {
                throw ValidationException::withMessages([
                    $key => ["{$key} must reference a ready {$brandingUploadMap[$key]} upload."],
                ]);
            }
        }
    }
}
