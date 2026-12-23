<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $cache_key
 * @property int $user_id
 * @property int $prompt_version_id
 * @property string $corpus_epoch
 * @property array<string, mixed> $result
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AiResponseCache extends Model
{
    protected $fillable = [
        'cache_key',
        'user_id',
        'prompt_version_id',
        'corpus_epoch',
        'result',
        'expires_at',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'prompt_version_id' => 'integer',
            'result' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
