<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\DiagnosticsService;
use App\Services\RuntimeSettingsService;
use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RuntimeSettingsDiagnosticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_override_precedence_prefers_db_over_config_defaults(): void
    {
        $settings = app(RuntimeSettingsService::class);
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);

        $this->assertSame(config('vibekit.branding.name'), $settings->get('branding_name'));

        $settings->set('branding_name', 'Acme Portal', $admin, 'Rebrand');

        $this->assertSame('Acme Portal', $settings->get('branding_name'));
        $this->getJson('/api/v1/branding')
            ->assertOk()
            ->assertJsonPath('data.name', 'Acme Portal');
    }

    public function test_secrets_are_encrypted_masked_and_sudo_gated(): void
    {
        $settings = app(RuntimeSettingsService::class);
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);

        // Sensitive write without sudo must be rejected
        try {
            $settings->set('gemini_api_key', 'AIzaSyTestSecret123', $admin, 'Set key', sudoConfirmed: false);
            $this->fail('Expected ApiException for missing sudo.');
        } catch (ApiException $e) {
            $this->assertSame(403, $e->statusCode);
            $this->assertSame('sudo_required', $e->errorCode);
        }

        // With sudo confirmed, secret is encrypted and masked in display + audit
        $settings->set('gemini_api_key', 'AIzaSyTestSecret123', $admin, 'Set key', sudoConfirmed: true);

        $row = AppSetting::query()->where('key', 'gemini_api_key')->first();
        $this->assertNotNull($row);
        $this->assertNull($row->value_jsonb);
        $this->assertNotNull($row->value_ciphertext);
        $this->assertStringNotContainsString('AIzaSyTestSecret123', (string) $row->value_ciphertext);

        $display = $settings->allForDisplay();
        $this->assertNull($display['gemini_api_key']['value']);
        $this->assertSame('Configured', $display['gemini_api_key']['status']);
        $this->assertSame('Missing', $display['turnstile_secret_key']['status']);

        $this->assertDatabaseHas('audit_events', [
            'action' => 'settings.updated',
            'subject_id' => 'gemini_api_key',
        ]);
    }

    public function test_invalid_feature_combinations_are_rejected(): void
    {
        $settings = app(RuntimeSettingsService::class);
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);

        $this->expectException(ValidationException::class);
        $settings->set('flag_turnstile_enabled', true, $admin, 'Enable Turnstile', sudoConfirmed: true);
    }

    public function test_stale_worker_refreshes_when_settings_revision_advances(): void
    {
        $settings = app(RuntimeSettingsService::class);
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);

        $this->assertFalse($settings->flag('flag_referrals_enabled'));
        $initialRevision = $settings->loadedRevision();

        // Simulate another process updating settings_revisions and app_settings directly
        $settings->set('flag_referrals_enabled', true, $admin, 'Enable referrals', sudoConfirmed: true);

        // Next read / worker refresh sees the new revision and reloads
        $settings->refreshIfStale();
        $this->assertGreaterThan((int) $initialRevision, (int) $settings->loadedRevision());
        $this->assertTrue($settings->flag('flag_referrals_enabled'));
    }

    public function test_maintenance_mode_exemptions_and_audited_recovery(): void
    {
        $settings = app(RuntimeSettingsService::class);
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);

        $settings->set('flag_maintenance_mode', true, $admin, 'Planned maintenance', sudoConfirmed: true);

        // Product routes return 503 with Retry-After
        $this->getJson('/api/v1/branding')
            ->assertStatus(503)
            ->assertHeader('Retry-After', '300')
            ->assertJsonPath('error.code', 'maintenance');

        $this->get('/')->assertStatus(503)->assertHeader('Retry-After', '300');

        // Health check, login, and admin recovery path remain exempt
        $this->get('/up')->assertOk();
        $this->get('/login')->assertOk();
        $this->actingAs($admin)->get('/admin')->assertForbidden(); // Not 503 (exempt from maintenance, gated by TOTP)

        // Audited recovery command restores service
        $exitCode = Artisan::call('vibekit:recover-maintenance', [
            '--reason' => 'Maintenance window complete',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertFalse($settings->flag('flag_maintenance_mode'));
        $this->assertDatabaseHas('audit_events', [
            'action' => 'settings.maintenance_recovered',
            'outcome' => 'success',
        ]);

        $this->getJson('/api/v1/branding')->assertOk();
    }

    public function test_bootstrap_diagnostics_only_exposes_configured_or_missing(): void
    {
        $diagnostics = app(DiagnosticsService::class)->bootstrapDiagnostics();

        $this->assertSame('Configured', $diagnostics['app_key']);
        $this->assertSame('Configured', $diagnostics['database']);
        $this->assertSame(in_array(DB::getDriverName(), ['pgsql', 'mariadb'], true) ? 'Configured' : 'Missing', $diagnostics['pgvector']);

        foreach ($diagnostics as $status) {
            $this->assertContains($status, ['Configured', 'Missing']);
        }
    }
}
