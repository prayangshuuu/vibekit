<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserTotpCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class UiAndAdminSurfaceTest extends TestCase
{
    use RefreshDatabase;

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
}
