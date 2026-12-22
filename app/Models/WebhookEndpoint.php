<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $url
 * @property list<string> $subscribed_events
 * @property string $signing_secret_ciphertext
 * @property string|null $previous_secret_ciphertext
 * @property Carbon|null $previous_secret_expires_at
 * @property bool $enabled
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WebhookEndpoint extends Model
{
    protected $fillable = [
        'user_id',
        'url',
        'subscribed_events',
        'signing_secret_ciphertext',
        'previous_secret_ciphertext',
        'previous_secret_expires_at',
        'enabled',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<WebhookDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'endpoint_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'subscribed_events' => 'array',
            'previous_secret_expires_at' => 'datetime',
            'enabled' => 'boolean',
        ];
    }
}
