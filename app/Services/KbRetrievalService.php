<?php

namespace App\Services;

use App\Contracts\GeminiClientInterface;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class KbRetrievalService
{
    public const MAX_CONTEXT_TOKENS = 2_000;

    public function __construct(private readonly GeminiClientInterface $gemini) {}

    /**
     * @return list<array{chunk_id: int, document_id: int, title: string, content: string, similarity: float, token_count: int}>
     */
    public function retrieve(
        User $user,
        string $queryText,
        int $topK = 5,
        float $minSimilarity = 0.65,
        int $maxContextTokens = self::MAX_CONTEXT_TOKENS,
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

        $driver = DB::getDriverName();
        if (! in_array($driver, ['pgsql', 'mariadb'], true)) {
            return [];
        }
        $distance = $driver === 'mariadb' ? 'VEC_DISTANCE_COSINE(c.embedding, VEC_FromText(?))' : '(c.embedding <=> ?::vector)';

        $literal = '['.implode(',', array_map(static fn (float $v): string => sprintf('%.8F', $v), $queryVector)).']';

        $sql = "
            SELECT
                c.id AS chunk_id,
                c.document_id,
                d.title,
                c.content,
                c.token_count,
                (1 - {$distance}) AS similarity
            FROM kb_chunks c
            INNER JOIN kb_documents d ON d.id = c.document_id AND d.active_revision_id = c.revision_id
            WHERE c.embedding_profile = ?
              AND c.embedding IS NOT NULL
              AND d.visibility <> 'hidden'
              AND (d.visibility = 'global' OR (d.visibility = 'private' AND d.owner_id = ?))
            ORDER BY {$distance} ASC
            LIMIT ?
        ";

        $bindings = [$literal, $profile, $user->id, $literal, $topK];
        $rows = DB::select($sql, $bindings);

        // The similarity cutoff is applied below, not in SQL. Too few rows here therefore means the index
        // missed permitted chunks, never that they were poor matches, and only that is worth an exact scan.
        if ($driver === 'pgsql' && count($rows) < $topK) {
            $rows = DB::transaction(static function () use ($sql, $bindings): array {
                DB::statement('SET LOCAL enable_indexscan = off');
                DB::statement('SET LOCAL enable_bitmapscan = off');

                return DB::select($sql, $bindings);
            });
        }

        $selected = [];
        $usedTokens = 0;

        foreach ($rows as $row) {
            // Rows come nearest first, so the rest are further away still.
            if ((float) $row->similarity < $minSimilarity) {
                break;
            }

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
