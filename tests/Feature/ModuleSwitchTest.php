<?php

namespace Tests\Feature;

use App\Enums\Module;
use App\Enums\UserRole;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Models\Upload;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\RuntimeSettingsService;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class ModuleSwitchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $totp = app(TotpService::class);
        $totp->confirmEnrollment($this->admin, (new Google2FA)->getCurrentOtp($totp->beginEnrollment($this->admin)['secret']));
        $this->admin->refresh();
    }

    private function switchAll(bool $on): void
    {
        app(RuntimeSettingsService::class)->update([
            'gemini_api_key' => 'key',
            'flag_tickets_enabled' => $on,
            'flag_referrals_enabled' => $on,
            'flag_ai_enabled' => $on,
        ], $this->admin, 'Test');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function modules(): array
    {
        return [
            'tickets' => ['tickets', '#(^|/)(support-)?tickets#'],
            'referrals' => ['referrals', '#(^|/)referral|^r/#'],
            'ai' => ['ai', '#(^|/)ai(-|/|$)#'],
        ];
    }

    #[DataProvider('modules')]
    public function test_every_route_of_a_module_is_guarded(string $module, string $pattern): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $r): bool => preg_match($pattern, $r->uri()) === 1);
        $this->assertGreaterThan(3, $routes->count());

        foreach ($routes as $route) {
            $guards = array_filter($route->gatherMiddleware(), fn (mixed $m): bool => is_string($m) && str_starts_with($m, EnsureModuleEnabled::class.':'.$module));
            $this->assertNotEmpty($guards, implode('|', $route->methods()).' '.$route->uri().' stays open while the module is off');
        }
    }

    public function test_pages_api_and_admin_screens_close_and_open_with_their_module(): void
    {
        $pages = ['/tickets', '/referrals', '/ai'];
        $api = ['tickets', 'tickets/1', 'referrals/me', 'referrals/invites', 'ai/runs'];
        $adminApi = ['admin/tickets', 'admin/referrals/leaderboard'];
        $screens = ['support-tickets', 'referral-conversions', 'ai-runs', 'ai-prompts', 'ai-knowledge'];
        $referer = ['Referer' => (string) config('app.url')];

        $this->switchAll(false);
        $this->get('/r/ABC')->assertNotFound();
        $this->get('/referrals/invite/abc')->assertNotFound();
        $this->actingAs($this->user, 'web');
        foreach ($pages as $page) {
            $this->get($page)->assertNotFound();
        }
        foreach ($api as $path) {
            $this->getJson('/api/v1/'.$path, $referer)->assertForbidden()->assertJsonPath('error.code', 'feature_disabled');
        }
        $this->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('modules', ['tickets' => false, 'referrals' => false, 'ai' => false, 'registrations' => true]));

        $this->actingAs($this->admin, 'web');
        foreach ($adminApi as $path) {
            $this->getJson('/api/v1/'.$path, $referer)->assertForbidden()->assertJsonPath('error.code', 'feature_disabled');
        }
        foreach ($screens as $screen) {
            $this->get('/admin/'.$screen)->assertNotFound();
        }
        $home = $this->get('/admin')->assertOk()->assertSee('Recent activity');
        foreach ([...$screens, 'Unresolved tickets', 'Tickets needing attention', 'AI runs', 'AI tokens today'] as $text) {
            $home->assertDontSee($text);
        }
        $this->get('/admin/app-settings')->assertOk()->assertSee('Referrals'); // The switches themselves stay.

        $this->switchAll(true);
        foreach ($screens as $screen) {
            $this->get('/admin/'.$screen)->assertOk();
        }
        $this->get('/admin')->assertSee('Unresolved tickets')->assertSee('AI tokens today');
        $this->actingAs($this->user, 'web');
        foreach ($pages as $page) {
            $this->get($page)->assertOk();
        }
    }

    public function test_an_admin_page_that_is_already_open_stops_working_too(): void
    {
        $html = $this->actingAs($this->admin)->get('/admin/support-tickets')->assertOk()->getContent();
        preg_match_all('/wire:snapshot="([^"]+)"/', (string) $html, $found);
        $snapshot = collect($found[1])->map(fn (string $s): string => html_entity_decode($s))->first(fn (string $s): bool => str_contains($s, 'list-support-tickets') || str_contains($s, 'ListSupportTickets'));
        $this->assertIsString($snapshot);
        $uri = collect(Route::getRoutes()->getRoutes())->first(fn (RoutingRoute $r): bool => Str::is('livewire*/update', $r->uri()))->uri();
        $update = fn () => $this->withHeader('X-Livewire', '1')->postJson('/'.$uri, ['components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]]]);

        $update()->assertOk();
        $this->switchAll(false);
        $update()->assertForbidden();
    }

    public function test_notifications_files_and_api_docs_follow_the_switch(): void
    {
        $notifications = app(NotificationService::class);
        $notifications->notify($this->user, 'support.reply', 'Ticket answered', 'Body');
        $notifications->notify($this->user, 'account.notice', 'Hello', 'Body');
        $referer = ['Referer' => (string) config('app.url')];
        $this->actingAs($this->user, 'web');
        $id = $this->post('/api/v1/uploads', ['purpose' => 'ticket', 'file' => UploadedFile::fake()->createWithContent('a.txt', 'hi')], [...$referer, 'Accept' => 'application/json'])->assertCreated()->json('data.id');
        $link = URL::temporarySignedRoute('uploads.download', now()->addMinutes(5), ['upload' => Upload::query()->findOrFail($id)]);
        $this->get($link)->assertOk();
        $this->getJson('/api/v1/notifications', $referer)->assertJsonPath('meta.unread_count', 2);

        $this->switchAll(false);

        $this->getJson('/api/v1/notifications', $referer)->assertJsonPath('meta.unread_count', 1)->assertJsonCount(1, 'data')->assertDontSee('Ticket answered');
        $this->get($link)->assertNotFound();
        $this->getJson('/api/v1/uploads/'.$id, $referer)->assertForbidden();
        $this->post('/api/v1/uploads', ['purpose' => 'ticket', 'file' => UploadedFile::fake()->createWithContent('a.txt', 'hi')], [...$referer, 'Accept' => 'application/json'])->assertForbidden();

        $paths = implode(' ', array_keys($this->get('/docs/api/v1.json')->assertOk()->json('paths')));
        $this->assertStringContainsString('/faq', $paths);
        $this->assertDoesNotMatchRegularExpression('#tickets|referrals|/ai/#', $paths);
        $this->assertTrue(Module::Registrations->isOn());
    }
}
