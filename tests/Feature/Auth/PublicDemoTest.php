<?php

namespace Tests\Feature\Auth;

use App\Filament\Pages\AppSettings;
use App\Filament\Resources\FaqCategoryResource\Pages\ListFaqCategories;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Models\LegalDocument;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserTotpCredential;
use App\Services\AdminUserActionService;
use App\Services\RuntimeSettingsService;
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

    public function test_the_demo_admin_can_change_settings_and_users(): void
    {
        $person = User::factory()->create();
        $this->signIn('admin');
        // Filament's test helpers only fill in forms in the testing environment.
        $this->app['env'] = 'testing';
        // Livewire's test requests carry no session, unlike real ones.
        $this->app->rebinding('request', fn ($app, Request $request) => $request->setLaravelSession($app['session.store']));

        Livewire::test(AppSettings::class)
            ->callAction('announcement', ['message' => 'Hello', 'level' => 'info', 'reason' => 'x'])
            ->assertHasNoActionErrors();
        $this->assertSame('Hello', app(RuntimeSettingsService::class)->get('announcement_message'));

        Livewire::test(ListFaqCategories::class)->callAction('create', ['name' => 'New', 'slug' => 'new', 'sort_order' => 0, 'is_published' => true])->assertHasNoActionErrors();
        $this->assertSame(1, FaqCategory::query()->count());
        Livewire::test(ListUsers::class)->assertCanSeeTableRecords([$person]);
    }

    public function test_a_reset_undoes_visitors_changes_and_keeps_the_owners(): void
    {
        config(['vibekit.demo.announcement' => 'This is a demo.']);
        $settings = app(RuntimeSettingsService::class);
        $this->artisan('vibekit:provision-admin', ['--email' => 'owner@example.com', '--password' => 'a-long-password-1'])->assertSuccessful();
        $owner = User::query()->where('email_normalized', 'owner@example.com')->firstOrFail();
        $this->artisan('demo:reset')->assertSuccessful();

        $this->actingAs($owner);
        $settings->set('branding_tagline', 'By the owner', $owner);
        $settings->set('gemini_api_key', 'owner-key', $owner, sudoConfirmed: true);
        $kept = FaqCategory::query()->forceCreate(['name' => 'Kept', 'slug' => 'kept', 'sort_order' => 1, 'is_published' => true]);
        $question = FaqItem::query()->forceCreate(['category_id' => $kept->id, 'question' => 'Why?', 'answer_markdown' => 'a', 'answer_html' => 'a', 'sort_order' => 1, 'is_published' => true]);
        $this->app['auth']->forgetGuards();

        $user = $this->signIn('user');
        SupportTicket::query()->create(['user_id' => $user->id, 'subject' => 'By a visitor', 'status' => 'open', 'priority' => 'low']);
        $this->post('/logout');
        $admin = $this->signIn('admin');
        $settings->set('branding_name', 'Hacked', $admin);
        $settings->set('branding_tagline', 'Hacked', $admin);
        $settings->set('gemini_api_key', 'visitor-key', $admin, sudoConfirmed: true);
        $settings->set('announcement_message', 'Hacked', $admin);
        $settings->set('flag_maintenance_mode', true, $admin, sudoConfirmed: true);
        $kept->delete();
        FaqCategory::query()->forceCreate(['name' => 'Spam', 'slug' => 'spam', 'sort_order' => 1, 'is_published' => true]);
        $legal = LegalDocument::query()->forceCreate(['slug' => 'spam', 'title' => 'Spam', 'is_required' => true]);
        $promoted = User::factory()->create(['role' => 'admin']);
        $actions = app(AdminUserActionService::class);
        $actions->execute($admin, $owner, 'change_role', 'x', ['role' => 'user']);
        $actions->execute($admin, $owner, 'suspend', 'x');
        $admin->update(['name' => 'Hacked']);
        $this->app['auth']->forgetGuards();

        $this->artisan('demo:reset')->assertSuccessful();

        $this->assertSame('vibekit', $settings->get('branding_name'));
        $this->assertSame('By the owner', $settings->get('branding_tagline'));
        $this->assertSame('owner-key', $settings->get('gemini_api_key'));
        $this->assertSame('This is a demo.', $settings->get('announcement_message'));
        $this->assertFalse($settings->flag('flag_maintenance_mode'));
        $this->assertSame(['kept'], FaqCategory::query()->pluck('slug')->all());
        $this->assertSame([$question->id], FaqItem::query()->pluck('id')->all());
        $this->assertModelMissing($legal);
        $this->assertSame(0, SupportTicket::query()->count());
        $this->assertSame('user', $promoted->refresh()->role);
        $this->assertSame(['admin', 'active'], [$owner->refresh()->role, $owner->status]);
        $this->assertSame('Demo Admin', $admin->refresh()->name);
        $this->flushSession();
        $this->signIn('admin');
        $this->get('/admin')->assertOk();
    }

    public function test_the_first_reset_keeps_what_is_already_there(): void
    {
        FaqCategory::withoutEvents(fn () => FaqCategory::query()->forceCreate(['name' => 'Old', 'slug' => 'old', 'sort_order' => 1, 'is_published' => true]));

        $this->artisan('demo:reset')->assertSuccessful();

        $this->assertSame(1, FaqCategory::query()->count());
    }

    public function test_nothing_is_reset_or_copied_while_the_public_demo_is_off(): void
    {
        config(['vibekit.demo.public_login' => false]);
        app(RuntimeSettingsService::class)->set('branding_name', 'Mine');

        $this->artisan('demo:reset')->assertFailed();

        $this->assertSame('Mine', app(RuntimeSettingsService::class)->get('branding_name'));
        $this->assertDatabaseMissing('app_settings', ['key' => 'demo_owner_copy']);
    }

    public function test_visitors_do_not_see_each_others_ip_address(): void
    {
        $this->signIn('user');

        $this->getJson('/api/v1/me/sign-ins', ['Origin' => (string) config('app.url')])
            ->assertOk()->assertJsonPath('data.0.ip', 'Hidden');
    }

    public function test_the_owner_can_still_create_the_real_admin(): void
    {
        User::factory()->create(['role' => 'admin']);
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
