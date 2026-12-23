<?php

namespace App\Services;

use App\Contracts\GeminiClientInterface;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class KbRetrievalService
{
    public function __construct(private readonly GeminiClientInterface $gemini) {}

    /**
     * @return list<array{chunk_id: int, document_id: int, title: string, content: string, similarity: float, token_count: int}>
     */
    public function retrieve(
        User $user,
        string $queryText,
        int $topK = 5,
        float $minSimilarity = 0.65,
        int $maxContextTokens = 2000,
    ): array {
        $model = (string) config('services.gemini.embedding_model', 'gemini-embedding-001');
        $dims = (int) config('services.gemini.embedding_dimensions', 768);
        $profile = KbIngestionService::currentProfile();

        $queryVector = $this->gemini->embedText(
            model: $model,
            text: trim($queryText),
            taskType: 'RETRIEVAL_QUERY',
            dimensions: $dims,
        );

        if (count($queryVector) !== $dims) {
            throw new RuntimeException('Query embedding dimension mismatch.');
        }

        if (DB::getDriverName() !== 'pgsql') {
            return [];
        }

        $literal = '['.implode(',', array_map(static fn (float $v): string => sprintf('%.8F', $v), $queryVector)).']';

        $sql = "
            SELECT
                c.id AS chunk_id,
                c.document_id,
                d.title,
                c.content,
                c.token_count,
                (1 - (c.embedding <=> ?::vector)) AS similarity
            FROM kb_chunks c
            INNER JOIN kb_documents d ON d.id = c.document_id AND d.active_revision_id = c.revision_id
            WHERE c.embedding_profile = ?
              AND c.embedding IS NOT NULL
              AND d.visibility <> 'hidden'
              AND (d.visibility = 'global' OR (d.visibility = 'private' AND d.owner_id = ?))
              AND (1 - (c.embedding <=> ?::vector)) >= ?
            ORDER BY c.embedding <=> ?::vector ASC
            LIMIT ?
        ";

        $rows = DB::select($sql, [$literal, $profile, $user->id, $literal, $minSimilarity, $literal, $topK]);

        // Exact filtered fallback if ANN underfills
        if (count($rows) < $topK) {
            $rows = DB::transaction(static function () use ($sql, $literal, $profile, $user, $minSimilarity, $topK): array {
                DB::statement('SET LOCAL enable_indexscan = off');
                DB::statement('SET LOCAL enable_bitmapscan = off');

                return DB::select($sql, [$literal, $profile, $user->id, $literal, $minSimilarity, $literal, $topK]);
            });
        }

        $selected = [];
        $usedTokens = 0;

        foreach ($rows as $row) {
            $tokens = (int) $row->token_count;
            if ($usedTokens + $tokens > $maxContextTokens && $selected !== []) {
                break;
            }
            $usedTokens += $tokens;
            $selected[] = [
                'chunk_id' => (int) $row->chunk_id,
                'document_id' => (int) $row->document_id,
                'title' => (string) $row->title,
                'content' => (string) $row->content,
                'similarity' => (float) $row->similarity,
                'token_count' => $tokens,
            ];
        }

        return $selected;
    }
}
