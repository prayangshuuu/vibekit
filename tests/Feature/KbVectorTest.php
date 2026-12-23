<?php

namespace Tests\Feature;

use App\Contracts\GeminiClientInterface;
use App\Models\KbChunk;
use App\Models\KbDocument;
use App\Models\Upload;
use App\Models\User;
use App\Services\KbIngestionService;
use App\Services\KbRetrievalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KbVectorTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<float>
     */
    private function basisVector(int $dimIndex, int $dims = 768): array
    {
        $vec = array_fill(0, $dims, 0.0);
        $vec[$dimIndex] = 1.0;

        return $vec;
    }

    public function test_deterministic_chunking_upload_ingestion_and_atomic_revision_activation(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $words = array_map(static fn (int $i): string => "word{$i}", range(1, 650));
        $longText = implode(' ', $words);

        Storage::disk('local')->put('uploads/kb.txt', $longText);
        $upload = Upload::query()->create([
            'owner_id' => $user->id,
            'purpose' => 'ticket',
            'disk' => 'local',
            'object_key' => 'uploads/kb.txt',
            'file_name' => 'kb.txt',
            'detected_mime' => 'text/plain',
            'byte_size' => strlen($longText),
            'sha256' => hash('sha256', $longText),
            'status' => 'ready',
        ]);

        $this->app->instance(GeminiClientInterface::class, new class implements GeminiClientInterface
        {
            public function generateStructured(string $model, string $systemPrompt, string $userInput, array $responseSchema, int $maxOutputTokens = 1024): array
            {
                return ['raw_text' => '{}', 'input_tokens' => 0, 'output_tokens' => 0];
            }

            public function embedText(string $model, string $text, string $taskType = 'RETRIEVAL_DOCUMENT', int $dimensions = 768): array
            {
                $vec = array_fill(0, $dimensions, 0.0);
                $vec[0] = 1.0;

                return $vec;
            }
        });

        $ingestion = app(KbIngestionService::class);
        $doc = KbDocument::query()->create([
            'owner_id' => null,
            'title' => 'Product Guide',
            'visibility' => 'global',
        ]);

        $rev1 = $ingestion->ingestFromUpload($doc, $upload, $user);
        $rev1->refresh();

        $this->assertSame('active', $rev1->status);
        $this->assertSame(3, $rev1->chunk_count);
        $this->assertSame($rev1->id, $doc->fresh()->active_revision_id);

        // Wrong dimensions fail without activating revision 2
        $this->app->instance(GeminiClientInterface::class, new class implements GeminiClientInterface
        {
            public function generateStructured(string $model, string $systemPrompt, string $userInput, array $responseSchema, int $maxOutputTokens = 1024): array
            {
                return ['raw_text' => '{}', 'input_tokens' => 0, 'output_tokens' => 0];
            }

            public function embedText(string $model, string $text, string $taskType = 'RETRIEVAL_DOCUMENT', int $dimensions = 768): array
            {
                return [0.1, 0.2]; // Wrong dimensions
            }
        });

        $rev2 = app(KbIngestionService::class)->ingestText($doc, 'New content', actor: $user);
        $rev2->refresh();

        $this->assertSame('failed', $rev2->status);
        $this->assertSame('dimension_mismatch', $rev2->error_code);
        $this->assertSame($rev1->id, $doc->fresh()->active_revision_id);
    }

    public function test_scoped_retrieval_enforces_visibility_threshold_and_profile_isolation(): void
    {
        if (! in_array(DB::getDriverName(), ['pgsql', 'mariadb'], true)) {
            $this->markTestSkipped('Vector retrieval requires PostgreSQL with pgvector.');
        }

        $owner = User::factory()->create();
        $other = User::factory()->create();

        $vecMatch = $this->basisVector(0);
        $vecOrthogonal = $this->basisVector(1);

        $this->app->instance(GeminiClientInterface::class, new class($vecMatch) implements GeminiClientInterface
        {
            /** @param list<float> $vec */
            public function __construct(private readonly array $vec) {}

            public function generateStructured(string $model, string $systemPrompt, string $userInput, array $responseSchema, int $maxOutputTokens = 1024): array
            {
                return ['raw_text' => '{}', 'input_tokens' => 0, 'output_tokens' => 0];
            }

            public function embedText(string $model, string $text, string $taskType = 'RETRIEVAL_DOCUMENT', int $dimensions = 768): array
            {
                return $this->vec;
            }
        });

        $ingestion = app(KbIngestionService::class);

        $globalDoc = KbDocument::query()->create(['owner_id' => null, 'title' => 'Global Doc', 'visibility' => 'global']);
        $ownPrivateDoc = KbDocument::query()->create(['owner_id' => $owner->id, 'title' => 'Own Private', 'visibility' => 'private']);
        $otherPrivateDoc = KbDocument::query()->create(['owner_id' => $other->id, 'title' => 'Other Private', 'visibility' => 'private']);
        $hiddenDoc = KbDocument::query()->create(['owner_id' => null, 'title' => 'Hidden Doc', 'visibility' => 'hidden']);

        $ingestion->ingestText($globalDoc, 'Global match');
        $ingestion->ingestText($ownPrivateDoc, 'Own private match');
        $ingestion->ingestText($otherPrivateDoc, 'Other private secret');
        $ingestion->ingestText($hiddenDoc, 'Hidden secret');

        // Also add a low-similarity orthogonal chunk in a second global doc
        $this->app->instance(GeminiClientInterface::class, new class($vecOrthogonal) implements GeminiClientInterface
        {
            /** @param list<float> $vec */
            public function __construct(private readonly array $vec) {}

            public function generateStructured(string $model, string $systemPrompt, string $userInput, array $responseSchema, int $maxOutputTokens = 1024): array
            {
                return ['raw_text' => '{}', 'input_tokens' => 0, 'output_tokens' => 0];
            }

            public function embedText(string $model, string $text, string $taskType = 'RETRIEVAL_DOCUMENT', int $dimensions = 768): array
            {
                return $this->vec;
            }
        });

        $lowSimDoc = KbDocument::query()->create(['owner_id' => null, 'title' => 'Unrelated Doc', 'visibility' => 'global']);
        app(KbIngestionService::class)->ingestText($lowSimDoc, 'Orthogonal content');

        // Also add a chunk with a different embedding_profile on globalDoc's active revision to verify profile isolation
        $mismatchedChunk = KbChunk::query()->create([
            'document_id' => $globalDoc->id,
            'revision_id' => $globalDoc->fresh()->active_revision_id,
            'chunk_index' => 99,
            'content' => 'Legacy profile chunk',
            'content_hash' => hash('sha256', 'legacy'),
            'token_count' => 10,
            'embedding_profile' => 'legacy-model:768',
        ]);
        $literal = '['.implode(',', array_map(static fn (float $v): string => sprintf('%.8F', $v), $vecMatch)).']';
        $toVector = DB::getDriverName() === 'mariadb' ? 'VEC_FromText(?)' : '?::vector';
        DB::update("UPDATE kb_chunks SET embedding = {$toVector} WHERE id = ?", [$literal, $mismatchedChunk->id]);

        // Query using vecMatch
        $this->app->instance(GeminiClientInterface::class, new class($vecMatch) implements GeminiClientInterface
        {
            /** @param list<float> $vec */
            public function __construct(private readonly array $vec) {}

            public function generateStructured(string $model, string $systemPrompt, string $userInput, array $responseSchema, int $maxOutputTokens = 1024): array
            {
                return ['raw_text' => '{}', 'input_tokens' => 0, 'output_tokens' => 0];
            }

            public function embedText(string $model, string $text, string $taskType = 'RETRIEVAL_DOCUMENT', int $dimensions = 768): array
            {
                return $this->vec;
            }
        });

        // Every permitted chunk is found (two match, one is a poor match), so asking for three needs no exact scan.
        DB::enableQueryLog();
        $this->assertCount(2, app(KbRetrievalService::class)->retrieve($owner, 'Find matching docs', topK: 3));
        $this->assertStringNotContainsString('enable_indexscan', implode(' ', array_column(DB::getQueryLog(), 'query')));

        $results = app(KbRetrievalService::class)->retrieve($owner, 'Find matching docs');
        $titles = array_column($results, 'title');

        $this->assertCount(2, $results);
        $this->assertContains('Global Doc', $titles);
        $this->assertContains('Own Private', $titles);
        $this->assertNotContains('Other Private', $titles);
        $this->assertNotContains('Hidden Doc', $titles);
        $this->assertNotContains('Unrelated Doc', $titles);
        foreach ($results as $r) {
            $this->assertNotSame('Legacy profile chunk', $r['content']);
            $this->assertGreaterThanOrEqual(0.65, $r['similarity']);
        }
    }
}
