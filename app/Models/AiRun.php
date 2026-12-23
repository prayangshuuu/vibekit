<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $prompt_id
 * @property int $prompt_version_id
 * @property string|null $conversation_id
 * @property string|null $idempotency_key
 * @property string $input_text
 * @property string $status
 * @property array<string, mixed>|null $result
 * @property string|null $error_code
 * @property string $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $reserved_tokens
 * @property bool $cache_hit
 * @property int|null $latency_ms
 * @property Carbon|null $deadline_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AiRun extends Model
{
    protected $fillable = [
        'user_id',
        'prompt_id',
        'prompt_version_id',
        'conversation_id',
        'idempotency_key',
        'input_text',
        'status',
        'result',
        'error_code',
        'model',
        'input_tokens',
        'output_tokens',
        'reserved_tokens',
        'cache_hit',
        'latency_ms',
        'deadline_at',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<AiPrompt, $this>
     */
    public function prompt(): BelongsTo
    {
        return $this->belongsTo(AiPrompt::class, 'prompt_id');
    }

    /**
     * @return BelongsTo<AiPromptVersion, $this>
     */
    public function promptVersion(): BelongsTo
    {
        return $this->belongsTo(AiPromptVersion::class, 'prompt_version_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'prompt_id' => 'integer',
            'prompt_version_id' => 'integer',
            'result' => 'array',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'reserved_tokens' => 'integer',
            'cache_hit' => 'boolean',
            'latency_ms' => 'integer',
            'deadline_at' => 'datetime',
        ];
    }
}
