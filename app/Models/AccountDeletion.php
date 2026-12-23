<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $status
 * @property Carbon $requested_at
 * @property Carbon $purge_after
 * @property Carbon|null $purged_at
 * @property Carbon|null $recovered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AccountDeletion extends Model
{
    protected $fillable = [
        'user_id',
        'status',
        'requested_at',
        'purge_after',
        'purged_at',
        'recovered_at',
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
            'requested_at' => 'datetime',
            'purge_after' => 'datetime',
            'purged_at' => 'datetime',
            'recovered_at' => 'datetime',
        ];
    }
}
