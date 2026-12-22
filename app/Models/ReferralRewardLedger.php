<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $conversion_id
 * @property int $referrer_id
 * @property int $amount_cents
 * @property string $currency
 * @property string $reason
 * @property int|null $granted_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ReferralRewardLedger extends Model
{
    protected $table = 'referral_reward_ledger';

    protected $fillable = [
        'conversion_id',
        'referrer_id',
        'amount_cents',
        'currency',
        'reason',
        'granted_by',
    ];

    /**
     * @return BelongsTo<ReferralConversion, $this>
     */
    public function conversion(): BelongsTo
    {
        return $this->belongsTo(ReferralConversion::class, 'conversion_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'conversion_id' => 'integer',
            'referrer_id' => 'integer',
            'amount_cents' => 'integer',
            'granted_by' => 'integer',
        ];
    }
}
