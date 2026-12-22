<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $delivery_uuid
 * @property int $endpoint_id
 * @property int $user_id
 * @property int|null $domain_event_id
 * @property string $event
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $attempt_count
 * @property Carbon|null $next_attempt_at
 * @property Carbon|null $last_attempt_at
 * @property Carbon|null $leased_until
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WebhookDelivery extends Model
{
    protected $fillable = [
        'delivery_uuid',
        'endpoint_id',
        'user_id',
        'domain_event_id',
        'event',
        'payload',
        'status',
        'attempt_count',
        'next_attempt_at',
        'last_attempt_at',
        'leased_until',
    ];

    /**
     * @return BelongsTo<WebhookEndpoint, $this>
     */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'endpoint_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<WebhookDeliveryAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(WebhookDeliveryAttempt::class, 'delivery_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'endpoint_id' => 'integer',
            'user_id' => 'integer',
            'domain_event_id' => 'integer',
            'payload' => 'array',
            'attempt_count' => 'integer',
            'next_attempt_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'leased_until' => 'datetime',
        ];
    }
}
