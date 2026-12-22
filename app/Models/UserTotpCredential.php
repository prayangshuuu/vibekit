<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserTotpCredential extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'secret_ciphertext',
        'confirmed_at',
        'last_accepted_step',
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
            'confirmed_at' => 'datetime',
            'last_accepted_step' => 'integer',
        ];
    }
}
