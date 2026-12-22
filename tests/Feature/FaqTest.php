<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\FaqService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FaqTest extends TestCase
{
    use RefreshDatabase;

    public function test_faq_publishing_markdown_sanitization_full_text_search_and_pagination(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $faq = app(FaqService::class);

        $billing = $faq->upsertCategory('billing', 'Billing', sortOrder: 2, isPublished: true, actor: $admin);
        $security = $faq->upsertCategory('security', 'Security', sortOrder: 1, isPublished: true, actor: $admin);
        $hiddenCat = $faq->upsertCategory('internal', 'Internal Drafts', sortOrder: 3, isPublished: false, actor: $admin);

        $faq->createItem(
            category: $security,
            question: 'How do passkeys work?',
            answerMarkdown: "Passkeys use WebAuthn.<script>alert(1)</script>\n\n[Link](javascript:alert(1))",
            sortOrder: 1,
            isPublished: true,
            actor: $admin,
        );

        $faq->createItem(
            category: $billing,
            question: 'How do I download invoices?',
            answerMarkdown: 'Visit the billing portal to download PDF invoices.',
            sortOrder: 1,
            isPublished: true,
            actor: $admin,
        );

        $faq->createItem(
            category: $billing,
            question: 'Unpublished draft question',
            answerMarkdown: 'Should never appear publicly.',
            sortOrder: 2,
            isPublished: false,
            actor: $admin,
        );

        $faq->createItem(
            category: $hiddenCat,
            question: 'Item in unpublished category',
            answerMarkdown: 'Also hidden.',
            sortOrder: 1,
            isPublished: true,
            actor: $admin,
        );

        // Published categories sorted by sort_order
        $this->getJson('/api/v1/faq/categories')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.slug', 'security')
            ->assertJsonPath('data.1.slug', 'billing');

        // Public list excludes drafts and unpublished categories, and sanitizes HTML
        $list = $this->getJson('/api/v1/faq')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $securityHtml = $list->json('data.0.answer_html');
        $this->assertStringNotContainsString('<script>', $securityHtml);
        $this->assertStringNotContainsString('javascript:', $securityHtml);

        // Full-text search
        $this->getJson('/api/v1/faq?q=invoices')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.question', 'How do I download invoices?');

        // Category filter + pagination
        $this->getJson('/api/v1/faq?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/faq?category=security')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.category_slug', 'security');

        // Public Inertia /faq page renders
        $this->get('/faq?q=WebAuthn')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('faq/index')
                ->has('items', 1)
                ->has('categories', 2)
            );
    }
}
