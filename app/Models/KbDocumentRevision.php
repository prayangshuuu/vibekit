<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $document_id
 * @property int $revision_number
 * @property int|null $upload_id
 * @property string $content_hash
 * @property string $embedding_profile
 * @property string $status
 * @property int $chunk_count
 * @property string|null $error_code
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class KbDocumentRevision extends Model
{
    protected $fillable = [
        'document_id',
        'revision_number',
        'upload_id',
        'content_hash',
        'embedding_profile',
        'status',
        'chunk_count',
        'error_code',
    ];

    /**
     * @return BelongsTo<KbDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(KbDocument::class, 'document_id');
    }

    /**
     * @return HasMany<KbChunk, $this>
     */
    public function chunks(): HasMany
    {
        return $this->hasMany(KbChunk::class, 'revision_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_id' => 'integer',
            'revision_number' => 'integer',
            'upload_id' => 'integer',
            'chunk_count' => 'integer',
        ];
    }
}
