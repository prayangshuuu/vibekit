<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $prompt_key
 * @property string $conversation_id
 * @property string $role
 * @property string $content_ciphertext
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AiConversationMessage extends Model
{
    protected $fillable = [
        'user_id',
        'prompt_key',
        'conversation_id',
        'role',
        'content_ciphertext',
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
        ];
    }
}
