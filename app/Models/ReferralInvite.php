<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $referrer_id
 * @property string $email_normalized
 * @property string $email_masked
 * @property string $token_hash
 * @property string $status
 * @property Carbon $expires_at
 * @property int|null $accepted_user_id
 * @property Carbon|null $accepted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ReferralInvite extends Model
{
    protected $fillable = [
        'referrer_id',
        'email_normalized',
        'email_masked',
        'token_hash',
        'status',
        'expires_at',
        'accepted_user_id',
        'accepted_at',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'referrer_id' => 'integer',
            'accepted_user_id' => 'integer',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }
}
