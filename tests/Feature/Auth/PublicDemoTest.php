<?php

namespace Tests\Feature\Auth;

use App\Filament\Pages\AppSettings;
use App\Filament\Resources\FaqCategoryResource\Pages\ListFaqCategories;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\AuditEvent;
use App\Models\FaqCategory;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserTotpCredential;
use App\Services\RuntimeSettingsService;
use App\Support\Api\ApiException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class PublicDemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['vibekit.demo_mode' => false, 'vibekit.demo.public_login' => true]);
        $this->app['env'] = 'production';
        // Laravel only skips this by itself when the environment is "testing".
        $this->withoutMiddleware([ValidateCsrfToken::class, VerifyCsrfToken::class]);
    }

    private function signIn(string $role): User
    {
        $this->post('/login/demo', ['role' => $role])->assertRedirect($role === 'admin' ? '/admin' : '/dashboard');

        return User::query()->where('email_normalized', "demo.{$role}@vibekit.local")->firstOrFail();
    }

    public function test_both_roles_can_sign_in_in_production_and_only_when_switched_on(): void
    {
        $this->signIn('user');
        $this->get('/dashboard')->assertOk();
        $this->post('/logout');
        $this->signIn('admin');
        $this->post('/logout')->assertRedirect();
        $this->assertGuest();

        config(['vibekit.demo.public_login' => false]);
        $this->post('/login/demo', ['role' => 'user'])->assertNotFound();
    }

    public function test_the_published_password_and_authenticator_secret_do_not_work(): void
    {
        $admin = $this->signIn('admin');

        $this->assertFalse(Hash::check('password', (string) $admin->password));
        $this->assertNotSame('JBSWY3DPEHPK3PXP', Crypt::decryptString(UserTotpCredential::query()->where('user_id', $admin->id)->firstOrFail()->secret_ciphertext));
    }

    public function test_signing_in_again_keeps_other_visitors_signed_in(): void
    {
        $password = $this->signIn('admin')->password;
        $this->post('/logout');

        $this->assertSame($password, $this->signIn('admin')->password);
    }

    public function test_an_account_registered_with_the_admin_address_cannot_keep_its_password(): void
    {
        User::factory()->create(['email' => 'demo.admin@vibekit.local', 'password' => Hash::make('attacker-knows-this')]);

        $this->assertFalse(Hash::check('attacker-knows-this', (string) $this->signIn('admin')->password));
    }

    public function test_the_demo_admin_can_open_every_page(): void
    {
        $settings = app(RuntimeSettingsService::class);
        $settings->set('gemini_api_key', 'test', sudoConfirmed: true);
        foreach (['flag_ai_enabled', 'flag_referrals_enabled', 'flag_tickets_enabled'] as $flag) {
            $settings->set($flag, true, sudoConfirmed: true);
        }
        $this->signIn('admin');

        foreach (['', '/users', '/support-tickets', '/ai-prompts', '/ai-runs', '/ai-knowledge', '/audit-events', '/faq', '/faq-categories',
            '/legal', '/referral-conversions', '/webhook-deliveries', '/app-settings', '/sign-in-settings'] as $page) {
            $this->get('/admin'.$page)->assertOk();
        }
    }

    public function test_the_demo_admin_cannot_change_settings_or_records(): void
    {
        $admin = $this->signIn('admin');
        // Filament's test helpers only fill in forms in the testing environment.
        $this->app['env'] = 'testing';
        // Livewire's test requests carry no session, unlike real ones.
        $this->app->rebinding('request', fn ($app, Request $request) => $request->setLaravelSession($app['session.store']));

        Livewire::test(AppSettings::class)
            ->callAction('maintenance', ['enabled' => true, 'reason' => 'x'])
            ->assertNotified('The demo admin can look at everything but cannot change it.');
        $this->assertFalse(app(RuntimeSettingsService::class)->flag('flag_maintenance_mode'));

        try {
            Livewire::test(ListFaqCategories::class)->callAction('create', ['name' => 'Spam', 'slug' => 'spam']);
        } catch (ApiException $e) {
            $this->assertSame('demo_read_only', $e->errorCode);
        }
        $this->assertSame(0, FaqCategory::query()->count());

        foreach ([fn () => $admin->update(['name' => 'Hacked']), fn () => $admin->delete(), fn () => User::factory()->create()] as $change) {
            try {
                $change();
                $this->fail('The change was not blocked.');
            } catch (ApiException $e) {
                $this->assertSame('demo_read_only', $e->errorCode);
            }
        }
    }

    public function test_the_demo_admin_only_sees_demo_records(): void
    {
        $real = User::factory()->create(['email' => 'real.person@example.com']);
        SupportTicket::query()->create(['user_id' => $real->id, 'subject' => 'Private problem', 'status' => 'open', 'priority' => 'urgent']);
        AuditEvent::query()->create(['actor_id' => $real->id, 'actor_ref' => 'x', 'subject_type' => 'user', 'subject_id' => '1', 'action' => 'real.action', 'outcome' => 'success', 'occurred_at' => now(), 'request_id' => 'r', 'metadata' => []]);
        $this->signIn('user');
        $this->post('/logout');
        $admin = $this->signIn('admin');

        $this->assertSame(2, User::query()->count());
        $this->assertSame(0, SupportTicket::query()->count());
        $this->assertSame(0, AuditEvent::query()->where('action', 'real.action')->count());
        Livewire::test(ListUsers::class)->assertCanSeeTableRecords([$admin])->assertCanNotSeeTableRecords([$real]);
        $this->get('/admin')->assertOk()->assertDontSee('Private problem')->assertDontSee('real.person@example.com');
        $this->getJson('/api/v1/admin/users', ['Origin' => (string) config('app.url')])->assertDontSee('real.person@example.com');
    }

    public function test_visitors_do_not_see_each_others_ip_address(): void
    {
        $this->signIn('user');

        $this->getJson('/api/v1/me/sign-ins', ['Origin' => (string) config('app.url')])
            ->assertOk()->assertJsonPath('data.0.ip', 'Hidden');
    }

    public function test_the_owner_can_still_create_the_real_admin(): void
    {
        $this->signIn('admin');
        $this->post('/logout');
        $this->app['auth']->forgetGuards();

        $this->artisan('vibekit:provision-admin', ['--email' => 'owner@example.com', '--password' => 'a-long-password-1'])->assertSuccessful();
        $owner = User::query()->where('email_normalized', 'owner@example.com')->firstOrFail();

        $this->actingAs($owner);
        $owner->update(['name' => 'Owner']);
        $this->assertSame('Owner', $owner->refresh()->name);
    }

    public function test_the_api_docs_are_public_only_while_the_demo_is_on(): void
    {
        $this->get('/docs/api')->assertOk();
        $this->get('/docs/api/v1.json')->assertOk();

        config(['vibekit.demo.public_login' => false]);
        $this->get('/docs/api')->assertForbidden();
    }
}
