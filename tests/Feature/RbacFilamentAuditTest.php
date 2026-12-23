<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserPlan;
use App\Services\AuditService;
use App\Services\EntitlementResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class RbacFilamentAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_boundaries_separate_user_dashboard_and_admin_panel(): void
    {
        $regularUser = User::factory()->create(['role' => UserRole::User->value]);
        $adminWithoutTotp = User::factory()->create(['role' => UserRole::Admin->value]);

        // User can access /dashboard, forbidden on /admin
        $this->actingAs($regularUser)->get('/dashboard')->assertOk();
        $this->actingAs($regularUser)->get('/admin')->assertForbidden();

        // Admin cannot enter user /dashboard
        $this->actingAs($adminWithoutTotp)->get('/dashboard')->assertForbidden();

        // Admin panel access is locked pending TOTP enrollment (Prompt 7)
        $this->actingAs($adminWithoutTotp)->get('/admin')->assertForbidden();
    }

    public function test_initial_operator_provisioning_is_restricted_to_one_time_bootstrap(): void
    {
        $exitCode = Artisan::call('vibekit:provision-admin', [
            '--email' => 'Operator@Example.com',
            '--name' => 'Initial Operator',
            '--password' => 'StrongOperatorPass123!',
        ]);

        $this->assertSame(0, $exitCode);

        $admin = User::query()->where('email_normalized', 'operator@example.com')->first();
        $this->assertNotNull($admin);
        $this->assertSame(UserRole::Admin->value, $admin->role);
        $this->assertFalse($admin->hasEnrolledTotp());
        $this->assertDatabaseHas('audit_events', [
            'action' => 'admin.provisioned',
            'outcome' => 'success',
            'subject_id' => (string) $admin->id,
        ]);

        // Second invocation must be denied
        $secondExitCode = Artisan::call('vibekit:provision-admin', [
            '--email' => 'second@example.com',
            '--name' => 'Second Admin',
            '--password' => 'StrongOperatorPass123!',
        ]);

        $this->assertSame(1, $secondExitCode);
        $this->assertDatabaseMissing('users', ['email_normalized' => 'second@example.com']);
        $this->assertDatabaseHas('audit_events', [
            'action' => 'admin.provision_denied',
            'outcome' => 'denied',
        ]);
    }

    public function test_audit_service_redacts_sensitive_metadata(): void
    {
        $actor = User::factory()->create();
        $audit = app(AuditService::class);

        $event = $audit->record(
            action: 'user.credentials_updated',
            outcome: 'success',
            actor: $actor,
            subjectType: 'user',
            subjectId: (string) $actor->id,
            reason: 'Test redaction',
            metadata: [
                'password' => 'super-secret-password',
                'nested' => [
                    'signing_secret' => 'whsec_12345',
                    'api_token' => 'tok_abc',
                    'safe_label' => 'keep-me',
                ],
            ],
        );

        /** @var array{password: string, nested: array<string, string>} $metadata */
        $metadata = $event->metadata;
        $this->assertSame('[REDACTED]', $metadata['password']);
        $this->assertSame('[REDACTED]', $metadata['nested']['signing_secret']);
        $this->assertSame('[REDACTED]', $metadata['nested']['api_token']);
        $this->assertSame('keep-me', $metadata['nested']['safe_label']);
    }

    public function test_entitlements_resolve_default_plan_and_never_elevate_roles(): void
    {
        $this->seed();

        $user = User::factory()->create(['role' => UserRole::User->value]);
        $resolver = app(EntitlementResolver::class);

        $defaults = $resolver->forUser($user);
        $this->assertSame(2, $defaults['webhooks_max_endpoints']);

        // Even if a plan contains role/is_admin keys, EntitlementResolver strips them and user remains non-admin
        $roguePlan = Plan::query()->create([
            'code' => 'pro-rogue',
            'name' => 'Pro Rogue',
            'entitlements' => [
                'role' => 'admin',
                'is_admin' => true,
                'webhooks_max_endpoints' => 25,
            ],
            'enabled' => true,
        ]);

        UserPlan::query()->create([
            'user_id' => $user->id,
            'plan_id' => $roguePlan->id,
            'assigned_at' => now(),
        ]);

        $resolved = $resolver->forUser($user);
        $this->assertArrayNotHasKey('role', $resolved);
        $this->assertArrayNotHasKey('is_admin', $resolved);
        $this->assertSame(25, $resolver->limit($user, 'webhooks_max_endpoints'));
        $this->assertFalse($user->fresh()->isAdmin());
        $this->actingAs($user)->get('/admin')->assertForbidden();
    }
}
