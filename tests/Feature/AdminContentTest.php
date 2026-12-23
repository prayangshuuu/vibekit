<?php

namespace Tests\Feature;

use App\Contracts\GeminiClientInterface;
use App\Enums\UserRole;
use App\Filament\Resources\AiPromptResource\Pages\ListAiPrompts;
use App\Filament\Resources\KbDocumentResource\Pages\ListKbDocuments;
use App\Filament\Resources\LegalDocumentResource\Pages\ListLegalDocuments;
use App\Filament\Resources\SupportTicketResource\Pages\ListSupportTickets;
use App\Models\AiPrompt;
use App\Models\KbDocument;
use App\Models\LegalDocument;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\KbIngestionService;
use App\Services\RuntimeSettingsService;
use App\Services\TicketService;
use App\Services\TotpService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminContentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $totp = app(TotpService::class);
        $totp->confirmEnrollment($this->admin, (new Google2FA)->getCurrentOtp($totp->beginEnrollment($this->admin)['secret']));
        $this->actingAs($this->admin->fresh());

        // Livewire's test requests carry no session, unlike real ones.
        $this->app->rebinding('request', fn ($app, Request $request) => $request->setLaravelSession($app['session.store']));
    }

    private function enableAi(): void
    {
        $settings = app(RuntimeSettingsService::class);
        $settings->update(['gemini_api_key' => 'plain-gemini-key', 'flag_ai_enabled' => true], $this->admin, 'Test');
    }

    public function test_cached_settings_never_contain_a_readable_secret(): void
    {
        $legacy = 'vibekit.runtime_settings.snapshot.0';
        Cache::forever($legacy, ['gemini_api_key' => 'plain-gemini-key']);
        $this->enableAi();

        $settings = app(RuntimeSettingsService::class);
        $this->assertSame('plain-gemini-key', $settings->get('gemini_api_key'));

        $cached = Cache::get('vibekit.runtime_settings.encrypted_snapshot.'.$settings->currentRevision());
        $this->assertIsArray($cached);
        $this->assertNotEmpty($cached['gemini_api_key']);
        $this->assertStringNotContainsString('plain-gemini-key', serialize($cached));
        $this->assertNull(Cache::get($legacy), 'readable copies from earlier releases are removed');

        // Another process reads the same value from that cache.
        $this->app->forgetInstance(RuntimeSettingsService::class);
        $this->assertSame('plain-gemini-key', app(RuntimeSettingsService::class)->get('gemini_api_key'));
    }

    public function test_admin_replies_to_a_ticket_and_notes_stay_internal(): void
    {
        $user = User::factory()->create();
        $ticket = app(TicketService::class)->create($user, 'Cannot pay', 'My card <b>fails</b>');
        $conversation = TestAction::make('conversation')->table($ticket);

        Livewire::test(ListSupportTickets::class)->mountAction($conversation)->assertMountedActionModalSee('My card <b>fails</b>');
        Livewire::test(ListSupportTickets::class)
            ->callAction($conversation, ['body' => 'Please try again', 'is_internal' => false])->assertHasNoActionErrors()
            ->callAction($conversation, ['body' => 'Bank issue?', 'is_internal' => true])->assertHasNoActionErrors()
            ->callAction($conversation, ['body' => ''])->assertHasActionErrors(['body']);

        $this->assertSame(1, $user->fresh()->hasMany(UserNotification::class)->where('type', 'support.reply')->count());
        $this->actingAs($user)->getJson("/api/v1/tickets/{$ticket->id}/messages")
            ->assertOk()->assertSee('Please try again')->assertDontSee('Bank issue?');
    }

    public function test_legal_document_from_draft_to_a_locked_published_version(): void
    {
        $page = Livewire::test(ListLegalDocuments::class);
        $page->callAction('create', ['title' => 'Accept', 'is_required' => true]);
        $this->assertDatabaseCount('legal_documents', 0);
        $page = Livewire::test(ListLegalDocuments::class)->callAction('create', ['title' => 'Terms', 'is_required' => true])->assertHasNoActionErrors();
        $terms = LegalDocument::query()->sole();
        $on = fn (string $action): TestAction => TestAction::make($action)->table($terms);

        $page->assertActionHidden($on('publish'))
            ->callAction($on('draft'), ['version' => '1.0', 'body' => 'Be **nice**'])
            ->callAction($on('draft'), ['version' => '1.0', 'body' => 'Be **kind**'])
            ->assertHasNoActionErrors();
        $this->assertSame(1, $terms->versions()->count());
        $this->get('/legal/terms')->assertNotFound();

        Livewire::test(ListLegalDocuments::class)->callAction($on('publish'), ['reason' => 'First version'])->assertHasNoActionErrors();
        $this->assertDatabaseHas('audit_events', ['action' => 'legal.published', 'reason' => 'First version']);
        $this->get('/legal/terms')->assertInertia(fn (AssertableInertia $p) => $p->where('document.version', '1.0')->where('document.content', '<p>Be <strong>kind</strong></p>'));
        $this->actingAs(User::factory()->create())->get('/tickets')->assertRedirect('/legal/accept');
        $this->actingAs($this->admin->fresh());

        // The version number is taken, and a published document can no longer be deleted.
        Livewire::test(ListLegalDocuments::class)->assertActionHidden($on('delete'))->callAction($on('draft'), ['version' => '1.0', 'body' => 'Changed']);
        $this->assertSame(1, $terms->versions()->count());
        Livewire::test(ListLegalDocuments::class)->callAction($on('settings'), ['title' => 'Terms of service', 'is_required' => false])->assertHasNoActionErrors();
        $this->assertSame(['terms', false], [$terms->fresh()->slug, $terms->fresh()->is_required]);
        Livewire::test(ListLegalDocuments::class)->mountAction($on('history'))->assertMountedActionModalSee('0 accepted');
    }

    public function test_a_published_prompt_becomes_available_to_users(): void
    {
        $this->enableAi();
        $offered = function (array $expected): void {
            $this->actingAs(User::factory()->create())->get('/ai')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('prompts', $expected));
            $this->actingAs($this->admin->fresh());
        };

        Livewire::test(ListAiPrompts::class)->callAction('create', ['name' => 'Triage', 'key' => 'Bad Key', 'enabled' => true])->assertHasActionErrors(['key']);
        Livewire::test(ListAiPrompts::class)->callAction('create', ['name' => 'Triage', 'key' => 'support.triage', 'enabled' => true])->assertHasNoActionErrors();
        $prompt = AiPrompt::query()->sole();
        $on = fn (string $action): TestAction => TestAction::make($action)->table($prompt);
        $offered([]);

        // Starts from a working answer format; broken JSON is refused.
        Livewire::test(ListAiPrompts::class)->callAction($on('draft'), ['system_prompt' => 'Sort it', 'response_schema' => '{oops']);
        $this->assertSame(0, $prompt->versions()->count());
        Livewire::test(ListAiPrompts::class)->callAction($on('draft'), ['system_prompt' => 'Sort it'])->assertHasNoActionErrors();
        Livewire::test(ListAiPrompts::class)->callAction($on('draft'), ['model' => 'gemini-2.5-flash-lite'])->assertHasNoActionErrors();
        $this->assertSame('gemini-2.5-flash-lite', $prompt->versions()->sole()->model);

        Livewire::test(ListAiPrompts::class)->callAction($on('publish'), ['reason' => 'Go'])->assertHasNoActionErrors();
        $offered([['key' => 'support.triage', 'name' => 'Triage']]);

        Livewire::test(ListAiPrompts::class)->callAction($on('settings'), ['name' => 'Triage', 'enabled' => false])->assertHasNoActionErrors();
        $offered([]);
    }

    public function test_knowledge_documents_are_indexed_replaced_hidden_and_deleted(): void
    {
        $gemini = $this->mock(GeminiClientInterface::class);
        $gemini->shouldReceive('embedText')->andReturn(array_fill(0, 768, 0.1));
        $page = fn () => Livewire::test(ListKbDocuments::class);

        $page()->callAction('create', ['title' => 'Refunds', 'visible' => true, 'text' => 'Within 14 days']);
        $this->assertDatabaseCount('kb_documents', 0); // AI is off, so nothing may be sent to Gemini.

        $this->enableAi();
        $page()->callAction('create', ['title' => 'Refunds', 'visible' => true, 'text' => ''])->assertHasActionErrors(['text']);
        $page()->callAction('create', ['title' => 'Refunds', 'visible' => true, 'text' => 'Within 14 days'])->assertHasNoActionErrors();
        $doc = KbDocument::query()->sole();
        $first = $doc->active_revision_id;
        $this->assertNotNull($first);
        $this->assertDatabaseHas('kb_chunks', ['document_id' => $doc->id, 'content' => 'Within 14 days']);

        $on = fn (string $action): TestAction => TestAction::make($action)->table($doc);
        $page()->callAction($on('replace'), ['file' => UploadedFile::fake()->createWithContent('refunds.txt', 'Within 30 days')])->assertHasNoActionErrors();
        $this->assertGreaterThan($first, $doc->fresh()->active_revision_id);
        $this->assertDatabaseHas('kb_chunks', ['revision_id' => $doc->fresh()->active_revision_id, 'content' => 'Within 30 days']);

        $page()->callAction($on('settings'), ['title' => 'Refund policy', 'visible' => false])->assertHasNoActionErrors();
        $this->assertSame('hidden', $doc->fresh()->visibility);

        $page()->callAction($on('delete'))->assertHasNoActionErrors();
        $this->assertDatabaseCount('kb_documents', 0);
        $this->assertDatabaseCount('kb_chunks', 0);
    }

    public function test_a_late_older_revision_does_not_replace_a_newer_one(): void
    {
        $this->mock(GeminiClientInterface::class)->shouldReceive('embedText')->andReturn(array_fill(0, 768, 0.1));
        $doc = KbDocument::query()->create(['title' => 'Doc', 'visibility' => 'global']);
        $revision = fn (int $n) => $doc->revisions()->create(['revision_number' => $n, 'content_hash' => str_repeat('a', 64), 'embedding_profile' => KbIngestionService::currentProfile(), 'status' => 'pending']);
        [$old, $new] = [$revision(1), $revision(2)];

        app(KbIngestionService::class)->processRevision($new, 'new');
        app(KbIngestionService::class)->processRevision($old, 'old');

        $this->assertSame($new->id, $doc->fresh()->active_revision_id);
    }
}
