<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $document_id
 * @property int $revision_id
 * @property int $chunk_index
 * @property string $content
 * @property string $content_hash
 * @property int $token_count
 * @property string $embedding_profile
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class KbChunk extends Model
{
    protected $fillable = [
        'document_id',
        'revision_id',
        'chunk_index',
        'content',
        'content_hash',
        'token_count',
        'embedding_profile',
    ];

    /**
     * @return BelongsTo<KbDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(KbDocument::class, 'document_id');
    }

    /**
     * @return BelongsTo<KbDocumentRevision, $this>
     */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(KbDocumentRevision::class, 'revision_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_id' => 'integer',
            'revision_id' => 'integer',
            'chunk_index' => 'integer',
            'token_count' => 'integer',
        ];
    }
}
