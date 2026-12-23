<?php

namespace Tests\Feature;

use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Models\SignInEvent;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AuditService;
use App\Services\LegalService;
use App\Services\RuntimeSettingsService;
use App\Support\Api\AgentGuide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class AgentGuideTest extends TestCase
{
    use RefreshDatabase;

    private function enableEverything(): void
    {
        $settings = app(RuntimeSettingsService::class);
        $settings->set('gemini_api_key', 'test', sudoConfirmed: true);
        foreach (['flag_ai_enabled', 'flag_referrals_enabled', 'flag_tickets_enabled'] as $flag) {
            $settings->set($flag, true, sudoConfirmed: true);
        }
    }

    public function test_it_lists_every_endpoint_of_the_openapi_description(): void
    {
        $this->enableEverything();
        $response = $this->get('/docs/api/AGENT.md')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');
        $guide = (string) $response->getContent();

        /** @var array<string, array<string, mixed>> $paths */
        $paths = $this->get('/docs/api/v1.json')->json('paths');
        $count = 0;
        foreach ($paths as $path => $operations) {
            foreach (array_intersect(array_keys($operations), ['get', 'post', 'put', 'patch', 'delete']) as $method) {
                $this->assertStringContainsString('#### '.strtoupper($method).' '.substr($path, 3)."\n", $guide);
                $count++;
            }
        }
        $this->assertStringContainsString("all {$count} endpoints", $guide);
        $this->assertStringNotContainsString('&quot;', $guide);
        $this->assertStringNotContainsString('unknown;', $guide);
        $this->assertStringContainsString('legal_current: boolean;', $guide);
        $this->assertStringContainsString('avatar_url: string | null;', $guide);
        $this->assertStringNotContainsString('unknown[]', $guide);
        $this->assertStringNotContainsString('data: string[]', $guide);
    }

    public function test_every_api_route_is_described(): void
    {
        $names = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_starts_with($route->uri(), 'api/v1'))
            ->map(fn ($route): ?string => $route->getName())
            ->filter()->unique()->sort()->values()->all();
        $described = array_keys(AgentGuide::ROUTES);
        sort($described);

        $this->assertSame($names, $described);
    }

    public function test_described_responses_match_the_real_ones(): void
    {
        $this->enableEverything();
        $category = FaqCategory::query()->forceCreate(['slug' => 'general', 'name' => 'General', 'sort_order' => 1, 'is_published' => true]);
        FaqItem::query()->forceCreate(['category_id' => $category->id, 'question' => 'Why?', 'answer_markdown' => 'Because.', 'answer_html' => '<p>Because.</p>', 'sort_order' => 1, 'is_published' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->app->instance(LegalService::class, Mockery::mock(LegalService::class, static function (MockInterface $mock): void {
            $mock->shouldReceive('hasAcceptedCurrent')->andReturnTrue();
        })->makePartial());
        $admin->createToken('CI', ['profile:read'], now()->addDay());
        SupportTicket::query()->forceCreate(['user_id' => $admin->id, 'subject' => 'Help', 'status' => 'open', 'priority' => 'normal']);
        UserNotification::query()->forceCreate(['user_id' => $admin->id, 'type' => 'system', 'title' => 'Hi', 'body' => 'Hello', 'is_required' => false]);
        app(AuditService::class)->record(action: 'test', outcome: 'success', actor: $admin);
        SignInEvent::query()->forceCreate(['user_id' => $admin->id, 'method' => 'password', 'status' => 'success', 'occurred_at' => now()]);
        $this->actingAs($admin)->withSession(['auth_revision' => $admin->auth_revision, 'sudo_at' => now()->toIso8601String()]);

        foreach (['me.tokens.index', 'me.sign-ins', 'notifications.index', 'faq.index', 'faq.categories', 'admin.tickets.index', 'admin.audit-events.index'] as $route) {
            $response = $this->getJson(route("api.v1.{$route}"), ['Origin' => config('app.url')]);
            $this->assertSame(200, $response->status(), $route.$response->getContent());
            $json = $response->json();
            $described = AgentGuide::RESPONSES["api.v1.{$route}"];
            $this->assertNotEmpty($json['data'], $route);
            preg_match('/data: \{ (.+?) \}\[\]/', $described, $match);
            preg_match_all('/(\w+): /', (string) preg_replace('/Record<[^>]+>/', '', $match[1]), $fields);
            $this->assertSame(array_keys($json['data'][0]), $fields[1], $route);
            foreach (array_keys($json['meta'] ?? []) as $key) {
                $this->assertStringContainsString("{$key}: number", $described);
            }
        }
    }

    public function test_access_rules_come_from_the_routes(): void
    {
        $guide = (string) $this->get('/docs/api/AGENT.md')->getContent();

        foreach ([
            'GET /faq' => 'Public, no token',
            'GET /tickets' => 'Token with `tickets:read`',
            'POST /tickets' => 'Token with `tickets:write`',
            'POST /me/tokens' => 'BROWSER ONLY, tokens are refused, identity confirmed in the last 10 minutes',
            'GET /admin/users' => 'BROWSER ONLY, tokens are refused, admins',
        ] as $endpoint => $access) {
            $this->assertMatchesRegularExpression('~#### '.preg_quote($endpoint, '~').'\n\n[^\n]+\n\n- Access: '.preg_quote($access, '~').'\n~', $guide);
        }
    }

    public function test_the_docs_page_offers_it_and_both_are_closed_together(): void
    {
        $this->get('/docs/api')->assertOk()->assertSee('Copy AGENT.md')->assertSee('id="docs"', false);

        $this->app->detectEnvironment(fn (): string => 'production');
        $this->get('/docs/api/AGENT.md')->assertForbidden();
    }
}
