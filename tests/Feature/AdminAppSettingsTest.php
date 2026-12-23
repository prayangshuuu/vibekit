<?php

namespace Tests\Feature;

use App\Contracts\MalwareScanner;
use App\Enums\UserRole;
use App\Filament\Pages\AppSettings;
use App\Models\Upload;
use App\Models\User;
use App\Services\BrandingService;
use App\Services\RuntimeSettingsService;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminAppSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private RuntimeSettingsService $settings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $totp = app(TotpService::class);
        $totp->confirmEnrollment($this->admin, (new Google2FA)->getCurrentOtp($totp->beginEnrollment($this->admin)['secret']));
        $this->actingAs($this->admin->fresh());
        $this->settings = app(RuntimeSettingsService::class);

        // Livewire's test requests carry no session, unlike real ones.
        $this->app->rebinding('request', fn ($app, Request $request) => $request->setLaravelSession($app['session.store']));
        session()->put('sudo_at', now()->toIso8601String());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(string $action, array $data): void
    {
        Livewire::test(AppSettings::class)->callAction($action, [...$data, 'reason' => 'Test'])->assertHasNoActionErrors();
    }

    public function test_every_switch_is_saved_and_audited(): void
    {
        $this->get('/admin/app-settings')->assertOk()->assertSee('Maintenance mode');

        foreach (['registrations' => false, 'tickets' => false, 'referrals' => true, 'maintenance' => true] as $name => $value) {
            $flag = $name === 'maintenance' ? 'flag_maintenance_mode' : "flag_{$name}_enabled";
            $this->save($name, ['enabled' => $value]);
            $this->assertSame($value, $this->settings->flag($flag));
            $this->assertDatabaseHas('audit_events', ['action' => 'settings.updated', 'subject_id' => $flag, 'actor_id' => $this->admin->id, 'reason' => 'Test']);
        }
    }

    public function test_changes_need_a_confirmed_identity(): void
    {
        session()->forget('sudo_at');

        Livewire::test(AppSettings::class)->mountAction('maintenance')->assertRedirect('/sudo');
    }

    public function test_ai_needs_a_key_and_keeps_the_saved_one(): void
    {
        $this->save('ai', ['enabled' => true, 'api_key' => '']);
        $this->assertFalse($this->settings->flag('flag_ai_enabled'));

        $this->save('ai', ['enabled' => true, 'api_key' => 'gemini-test-key']);
        $this->assertTrue($this->settings->flag('flag_ai_enabled'));

        $this->save('ai', ['enabled' => false, 'api_key' => '']);
        $this->assertFalse($this->settings->flag('flag_ai_enabled'));
        $this->assertSame('gemini-test-key', $this->settings->get('gemini_api_key'));
    }

    public function test_announcement_can_be_set_and_removed(): void
    {
        $this->save('announcement', ['message' => 'Moving on <b>Friday</b>', 'level' => 'warning']);
        $this->get('/faq')->assertInertia(fn (AssertableInertia $p) => $p->where('branding.announcement', ['message' => 'Moving on Friday', 'level' => 'warning']));

        $this->save('announcement', ['message' => '', 'level' => 'info']);
        $this->get('/faq')->assertInertia(fn (AssertableInertia $p) => $p->where('branding.announcement', null));
    }

    public function test_closing_sign_ups_blocks_the_normal_form_too(): void
    {
        $this->settings->set('flag_registrations_enabled', false, $this->admin, 'Test', sudoConfirmed: true);
        Auth::guard('web')->logout();
        $input = ['name' => 'New', 'email' => 'new@example.com', 'password' => 'a-Long-passw0rd!', 'password_confirmation' => 'a-Long-passw0rd!'];

        $this->get('/register')->assertInertia(fn (AssertableInertia $p) => $p->where('registrationsOpen', false));
        $this->post('/register', $input)->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);

        $this->settings->set('flag_registrations_enabled', true, $this->admin, 'Test', sudoConfirmed: true);
        $this->post('/register', $input)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'new@example.com']);
    }

    public function test_admins_can_still_sign_in_and_end_maintenance(): void
    {
        $this->save('maintenance', ['enabled' => true]);

        $this->get('/faq')->assertStatus(503)->assertSee('down for maintenance');
        $this->postJson('/api/v1/tickets')->assertStatus(503);

        $livewire = collect(app('router')->getRoutes())->first(fn ($route) => str_starts_with($route->uri(), 'livewire') && str_ends_with($route->uri(), '/update'));
        $this->assertNotNull($livewire);
        foreach (['/two-factor-challenge', '/login/passkey/options', '/sudo', '/'.$livewire->uri()] as $path) {
            $this->assertNotSame(503, $this->post($path)->status(), $path);
        }

        $this->save('maintenance', ['enabled' => false]);
        $this->get('/faq')->assertOk();
    }

    public function test_branding_reaches_every_page_and_can_be_reset(): void
    {
        Storage::fake('local');
        $colors = ['primary_color' => '#7C3AED', 'accent_color' => '#2563eb'];
        $this->assertSame('', app(BrandingService::class)->themeCss());

        $this->save('branding', ['name' => 'Acme', 'tagline' => 'We build', ...$colors, 'light' => UploadedFile::fake()->image('logo.png', 64, 64)]);

        $page = $this->get('/faq')->assertOk()
            ->assertSee('<title inertia>Acme</title>', false)
            ->assertSee('--primary:#7c3aed;--primary-foreground:#ffffff', false)
            ->assertDontSee('--ring:#2563eb', false);
        $page->assertInertia(fn (AssertableInertia $p) => $p
            ->where('branding.logos', ['light_url' => '/branding/asset/light', 'dark_url' => '/branding/asset/light'])
            ->where('branding.favicon_url', '/favicon.ico'));
        $this->get('/admin')->assertSee('Acme')->assertSee('/branding/asset/light');

        // Saving again without a file keeps the logo.
        $this->save('branding', ['name' => 'Acme', 'tagline' => 'We ship', ...$colors]);
        $this->assertNotNull($this->settings->get('branding_light_upload_id'));

        $this->save('branding', ['name' => 'Acme', 'tagline' => 'We ship', ...$colors, 'reset_images' => true]);
        $this->assertNull($this->settings->get('branding_light_upload_id'));
        $this->get('/faq')->assertInertia(fn (AssertableInertia $p) => $p->where('branding.logos.light_url', '/logo.svg'));
    }

    public function test_dark_brand_color_is_not_used_on_a_dark_background(): void
    {
        $this->settings->set('branding_primary_color', '#1e1b4b', $this->admin, 'Test');
        $css = app(BrandingService::class)->themeCss();

        $this->assertStringContainsString('html:not(.dark){--primary:#1e1b4b', $css);
        $this->assertStringNotContainsString('html.dark', $css);
    }

    public function test_a_logo_that_fails_the_security_scan_changes_nothing(): void
    {
        Storage::fake('local');
        config(['vibekit.malware_scan.driver' => 'clamav']);
        $this->app->instance(MalwareScanner::class, new class implements MalwareScanner
        {
            public function isClean(string $bytes): bool
            {
                return false;
            }
        });
        Upload::creating(fn (Upload $upload) => $upload->status = 'pending');

        $this->save('branding', ['name' => 'Changed', 'tagline' => 'x', 'primary_color' => '#18181b', 'accent_color' => '#2563eb', 'light' => UploadedFile::fake()->image('logo.png', 64, 64)]);

        $this->assertSame('vibekit', $this->settings->get('branding_name'));
        $this->assertNull($this->settings->get('branding_light_upload_id'));
    }
}
