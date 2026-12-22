<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\LegalDocument;
use App\Models\User;
use App\Services\LegalService;
use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalTest extends TestCase
{
    use RefreshDatabase;

    public function test_markdown_is_sanitized_and_published_versions_are_immutable(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $legal = app(LegalService::class);

        $terms = LegalDocument::query()->create([
            'slug' => 'terms',
            'title' => 'Terms of Service',
            'is_required' => true,
        ]);

        $draft = $legal->createDraft(
            $terms,
            '2026-12-01',
            "# Terms\n\n<script>alert('xss')</script>\n\n[Click](javascript:alert(1)) **Safe**",
        );

        $published = $legal->publish($draft, $admin);

        $this->assertSame('published', $published->status);
        $this->assertStringNotContainsString('<script>', $published->body_html);
        $this->assertStringNotContainsString('javascript:', $published->body_html);
        $this->assertStringContainsString('<strong>Safe</strong>', $published->body_html);

        $this->expectException(ApiException::class);
        $legal->updateDraft($published, 'Tampered');
    }

    public function test_outdated_legal_gates_api_and_web_but_exempts_acceptance_and_logout(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $legal = app(LegalService::class);

        $terms = LegalDocument::query()->create(['slug' => 'terms', 'title' => 'Terms of Service', 'is_required' => true]);
        $privacy = LegalDocument::query()->create(['slug' => 'privacy', 'title' => 'Privacy Policy', 'is_required' => true]);

        $v1Terms = $legal->publish($legal->createDraft($terms, '1.0', 'Terms v1'), $admin);
        $v1Privacy = $legal->publish($legal->createDraft($privacy, '1.0', 'Privacy v1'), $admin);

        // Public legal endpoint works
        $this->getJson('/api/v1/legal')
            ->assertOk()
            ->assertJsonPath('data.terms.version', '1.0')
            ->assertJsonPath('data.privacy.version', '1.0');

        // /api/v1/me returns only id and legal_current=false
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => (string) $user->id,
                    'legal_current' => false,
                ],
            ]);

        // Protected API route blocked with 403 legal_acceptance_required
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->patchJson('/api/v1/me', ['name' => 'Blocked'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'legal_acceptance_required');

        // Protected web route redirects to /legal/accept
        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect('/legal/accept');

        // Stale version rejected with 409
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/me/legal-acceptances', [
                'terms_version' => '0.9',
                'privacy_version' => '1.0',
            ])
            ->assertConflict();

        // Accept current versions
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/me/legal-acceptances', [
                'terms_version' => $v1Terms->version,
                'privacy_version' => $v1Privacy->version,
            ])
            ->assertNoContent();

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.legal_current', true)
            ->assertJsonPath('data.email', $user->email);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk();

        // Publishing v2 re-gates the user
        $legal->publish($legal->createDraft($terms, '2.0', 'Terms v2'), $admin);

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->patchJson('/api/v1/me', ['name' => 'Re-gated'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'legal_acceptance_required');

        // Logout remains exempt
        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect('/');
    }
}
