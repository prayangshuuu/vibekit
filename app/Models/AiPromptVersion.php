<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $prompt_id
 * @property int $version
 * @property string $system_prompt
 * @property array<string, mixed> $response_schema
 * @property string $model
 * @property string $status
 * @property Carbon|null $published_at
 * @property int|null $published_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AiPromptVersion extends Model
{
    protected $fillable = [
        'prompt_id',
        'version',
        'system_prompt',
        'response_schema',
        'model',
        'status',
        'published_at',
        'published_by',
    ];

    /**
     * @return BelongsTo<AiPrompt, $this>
     */
    public function prompt(): BelongsTo
    {
        return $this->belongsTo(AiPrompt::class, 'prompt_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prompt_id' => 'integer',
            'version' => 'integer',
            'response_schema' => 'array',
            'published_at' => 'datetime',
            'published_by' => 'integer',
        ];
    }
}
