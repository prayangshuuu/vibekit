<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $referrer_id
 * @property int $referred_user_id
 * @property int|null $invite_id
 * @property string $source
 * @property string $status
 * @property string|null $abuse_reason
 * @property Carbon|null $qualified_at
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_reason
 * @property Carbon|null $rewarded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ReferralConversion extends Model
{
    protected $fillable = [
        'referrer_id',
        'referred_user_id',
        'invite_id',
        'source',
        'status',
        'abuse_reason',
        'qualified_at',
        'reviewed_by',
        'reviewed_at',
        'review_reason',
        'rewarded_at',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function referredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    /**
     * @return HasOne<ReferralRewardLedger, $this>
     */
    public function reward(): HasOne
    {
        return $this->hasOne(ReferralRewardLedger::class, 'conversion_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'referrer_id' => 'integer',
            'referred_user_id' => 'integer',
            'invite_id' => 'integer',
            'reviewed_by' => 'integer',
            'qualified_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'rewarded_at' => 'datetime',
        ];
    }
}
