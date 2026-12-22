<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuthChallenge extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'purpose',
        'challenge',
        'user_id',
        'session_fingerprint',
        'new_email_ciphertext',
        'verifier',
        'public_challenge',
        'attempts',
        'expires_at',
        'consumed_at',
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
            'public_challenge' => 'array',
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }
}
