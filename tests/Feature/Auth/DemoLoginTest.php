<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_login_signs_in_user_and_admin_when_enabled(): void
    {
        config(['vibekit.demo_mode' => true]);

        $this->post('/login/demo', ['role' => 'user'])
            ->assertRedirect('/dashboard');

        $user = auth()->user();
        $this->assertInstanceOf(User::class, $user);
        $this->assertSame(UserRole::User->value, $user->role);

        $this->post('/logout');

        $this->post('/login/demo', ['role' => 'admin'])
            ->assertRedirect('/admin');

        $admin = auth()->user();
        $this->assertInstanceOf(User::class, $admin);
        $this->assertSame(UserRole::Admin->value, $admin->role);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue($admin->hasEnrolledTotp());
        $this->get('/admin')->assertOk();
    }

    public function test_demo_login_returns_404_when_demo_mode_disabled(): void
    {
        config(['vibekit.demo_mode' => false]);

        $this->post('/login/demo', ['role' => 'user'])
            ->assertNotFound();
    }
}
