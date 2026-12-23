<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserTotpCredential;
use App\Services\RuntimeSettingsService;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class UiAndAdminSurfaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Pages of a module only exist while it is on.
        app(RuntimeSettingsService::class)->update(
            ['gemini_api_key' => 'key', 'flag_referrals_enabled' => true, 'flag_ai_enabled' => true],
            User::factory()->create(['role' => UserRole::Admin->value]),
            'Test',
        );
    }

    public function test_user_workspace_inertia_pages_render_for_verified_users(): void
    {
        $paths = ['/tickets', '/developer/tokens', '/developer/webhooks', '/referrals', '/ai', '/security/account'];

        foreach ($paths as $path) {
            $this->get($path)->assertRedirect('/login');
        }

        $user = User::factory()->create([
            'role' => UserRole::User->value,
            'email_verified_at' => now(),
        ]);

        foreach ($paths as $path) {
            $this->actingAs($user)->get($path)->assertOk();
        }
    }

    public function test_account_pages_render_for_users_and_admins(): void
    {
        $paths = ['/account/profile', '/account/appearance', '/security/password', '/security/mfa'];

        foreach ($paths as $path) {
            $this->get($path)->assertRedirect('/login');
        }

        foreach ([UserRole::User, UserRole::Admin] as $role) {
            $user = User::factory()->create(['role' => $role->value, 'email_verified_at' => now()]);

            foreach ($paths as $path) {
                $this->actingAs($user)->get($path)->assertOk();
            }
        }
    }

    public function test_filament_admin_resources_render_for_totp_enrolled_admin(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::User->value,
            'email_verified_at' => now(),
        ]);

        $admin = User::factory()->create([
            'role' => UserRole::Admin->value,
            'email_verified_at' => now(),
        ]);

        UserTotpCredential::query()->create([
            'user_id' => $admin->id,
            'secret_ciphertext' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
            'confirmed_at' => now(),
        ]);

        foreach ([
            '/admin/users',
            '/admin/audit-events',
            '/admin/support-tickets',
            '/admin/referral-conversions',
            '/admin/webhook-deliveries',
            '/admin/ai-runs',
        ] as $path) {
            $this->actingAs($user)->get($path)->assertForbidden();
            $this->actingAs($admin)->get($path)->assertOk();
        }
    }

    public function test_admin_dashboard_shows_what_needs_attention(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value, 'name' => 'Grace']);
        $totp = app(TotpService::class);
        $totp->confirmEnrollment($admin, (new Google2FA)->getCurrentOtp($totp->beginEnrollment($admin)['secret']));
        $user = User::factory()->create();
        foreach ([['Low one', 'low', 'open'], ['Burning <b>now</b>', 'urgent', 'open'], ['Finished', 'urgent', 'closed']] as [$subject, $priority, $status]) {
            SupportTicket::query()->create(['user_id' => $user->id, 'subject' => $subject, 'priority' => $priority, 'status' => $status]);
        }

        $this->actingAs($admin->fresh())->get('/admin')
            ->assertOk()
            ->assertSee('Welcome back, Grace')
            ->assertSeeInOrder(['Unresolved tickets', '2', '1 high priority'])
            ->assertSeeInOrder(['Burning <b>now</b>', 'Low one'])
            ->assertDontSee('Finished')
            ->assertSee('System health');
    }

    public function test_inertia_visits_learn_where_a_redirect_ended(): void
    {
        $this->get('/login', ['X-Inertia' => 'true'])->assertHeader('X-Response-Path', '/login');
        $this->get('/login')->assertHeaderMissing('X-Response-Path');
    }
}
