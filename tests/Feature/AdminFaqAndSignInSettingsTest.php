<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\SignInSettings;
use App\Filament\Resources\FaqCategoryResource\Pages\ListFaqCategories;
use App\Filament\Resources\FaqItemResource\Pages\ListFaqItems;
use App\Models\AuditEvent;
use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Models\User;
use App\Services\OAuthService;
use App\Services\RuntimeSettingsService;
use App\Services\TotpService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminFaqAndSignInSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $totp = app(TotpService::class);
        $totp->confirmEnrollment($admin, (new Google2FA)->getCurrentOtp($totp->beginEnrollment($admin)['secret']));
        $this->actingAs($admin->fresh());

        // Livewire's test requests carry no session, unlike real ones.
        $this->app->rebinding('request', fn ($app, Request $request) => $request->setLaravelSession($app['session.store']));
    }

    public function test_admin_can_create_edit_and_delete_faq_entries(): void
    {
        $this->get('/admin/faq')->assertOk()->assertSee('New question');

        foreach (['Billing', 'Billing', 'বিলিং'] as $name) {
            Livewire::test(ListFaqCategories::class)
                ->callAction('create', ['name' => $name, 'sort_order' => 1, 'is_published' => true])
                ->assertHasNoActionErrors();
        }
        $this->assertSame(3, FaqCategory::query()->distinct()->count('slug'));
        [$billing, $other] = FaqCategory::query()->orderBy('id')->get()->all();

        Livewire::test(ListFaqItems::class)
            ->callAction('create', ['category_id' => $billing->id, 'question' => 'How do I pay?', 'answer_markdown' => '**Card** <script>alert(1)</script>', 'sort_order' => 0, 'is_published' => true])
            ->assertHasNoActionErrors();
        $item = FaqItem::query()->sole();
        $this->assertStringContainsString('<strong>Card</strong>', $item->answer_html);
        $this->assertStringNotContainsString('<script', $item->answer_html);
        $this->getJson('/api/v1/faq')->assertJsonPath('data.0.question', 'How do I pay?');

        Livewire::test(ListFaqItems::class)
            ->callAction(TestAction::make('edit')->table($item), ['category_id' => $other->id, 'question' => 'Can I pay by card?', 'answer_markdown' => 'Yes', 'is_published' => false])
            ->assertHasNoActionErrors();
        $this->assertSame([$other->id, 'Can I pay by card?', false], [$item->fresh()->category_id, $item->fresh()->question, $item->fresh()->is_published]);
        $this->getJson('/api/v1/faq')->assertJsonCount(0, 'data');

        // Renaming keeps the public link.
        Livewire::test(ListFaqCategories::class)
            ->callAction(TestAction::make('edit')->table($billing), ['name' => 'Payments'])
            ->assertHasNoActionErrors();
        $this->assertSame(['billing', 'Payments'], [$billing->fresh()->slug, $billing->fresh()->name]);

        // A category with questions is protected; deleting it would take them along.
        Livewire::test(ListFaqCategories::class)->callAction(TestAction::make('delete')->table($other));
        $this->assertNotNull($other->fresh());

        Livewire::test(ListFaqItems::class)->callAction(TestAction::make('delete')->table($item));
        Livewire::test(ListFaqCategories::class)->callAction(TestAction::make('delete')->table($other));
        $this->assertNull($item->fresh());
        $this->assertNull($other->fresh());

        foreach (['faq.item.created', 'faq.item.updated', 'faq.item.deleted', 'faq.category.saved', 'faq.category.deleted'] as $action) {
            $this->assertDatabaseHas('audit_events', ['action' => $action, 'actor_id' => auth()->id()]);
        }
    }

    public function test_sign_in_settings_need_a_confirmed_identity(): void
    {
        $this->get('/admin/sign-in-settings')->assertOk()->assertSee('/oauth/google/callback');

        Livewire::test(SignInSettings::class)->mountAction('google')->assertRedirect('/sudo');
    }

    public function test_turnstile_is_only_enabled_with_a_secret_cloudflare_accepts(): void
    {
        session()->put('sudo_at', now()->toIso8601String());
        $settings = app(RuntimeSettingsService::class);
        $input = ['enabled' => true, 'key_id' => 'site-key', 'secret' => 'secret-key', 'reason' => 'Stop bots'];

        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()
            ->push(['success' => false, 'error-codes' => ['invalid-input-secret']], 200)
            ->push('down', 500)
            ->push(['success' => false, 'error-codes' => ['invalid-input-response']], 200)]);

        foreach (['wrong secret', 'Cloudflare down'] as $case) {
            Livewire::test(SignInSettings::class)->callAction('turnstile', $input);
            $this->assertFalse($settings->flag('flag_turnstile_enabled'), $case);
            $this->assertNull($settings->get('turnstile_site_key'), $case);
        }

        Livewire::test(SignInSettings::class)->callAction('turnstile', $input)->assertHasNoActionErrors();
        $this->assertTrue($settings->flag('flag_turnstile_enabled'));
        $this->assertStringNotContainsString('secret-key', AuditEvent::query()->get()->toJson());
        Livewire::test(SignInSettings::class)->mountAction('turnstile')->assertDontSee('secret-key')->assertSchemaStateSet(['key_id' => 'site-key', 'secret' => null]);

        Auth::guard('web')->logout();
        foreach (['/login', '/register', '/login/otp'] as $page) {
            $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('turnstileSiteKey', 'site-key'));
        }
    }

    public function test_social_providers_switch_independently_and_keep_a_saved_secret(): void
    {
        session()->put('sudo_at', now()->toIso8601String());
        $settings = app(RuntimeSettingsService::class);
        $save = fn (string $provider, bool $on, string $id, string $secret) => Livewire::test(SignInSettings::class)
            ->callAction($provider, ['enabled' => $on, 'key_id' => $id, 'secret' => $secret, 'reason' => 'Setup']);
        $enabled = fn (): array => app(OAuthService::class)->enabledProviders();

        $save('google', true, 'google-id', '');
        $this->assertSame([], $enabled(), 'a secret is required');

        $save('google', true, 'google-id', 'google-secret');
        $this->assertSame(['google'], $enabled());
        $save('github', true, 'github-id', 'github-secret');
        $this->assertSame(['google', 'github'], $enabled());

        $save('google', false, 'google-id', '');
        $this->assertSame(['github'], $enabled());
        $this->assertSame('google-secret', $settings->get('oauth_google_client_secret'));

        $save('github', false, 'github-id', '');
        $this->assertFalse($settings->flag('flag_oauth_enabled'));

        $save('google', true, 'google-id', '');
        $this->assertSame(['google'], $enabled());
    }
}
