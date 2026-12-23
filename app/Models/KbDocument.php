<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $owner_id
 * @property string $title
 * @property string $visibility
 * @property int|null $active_revision_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class KbDocument extends Model
{
    protected $fillable = [
        'owner_id',
        'title',
        'visibility',
        'active_revision_id',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<KbDocumentRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(KbDocumentRevision::class, 'document_id');
    }

    /**
     * @return HasOne<KbDocumentRevision, $this>
     */
    public function latestRevision(): HasOne
    {
        return $this->hasOne(KbDocumentRevision::class, 'document_id')->latestOfMany();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'owner_id' => 'integer',
            'active_revision_id' => 'integer',
        ];
    }
}
