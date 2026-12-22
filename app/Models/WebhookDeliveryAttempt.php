<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $delivery_id
 * @property int $number
 * @property string $status
 * @property int|null $http_status
 * @property int $duration_ms
 * @property string|null $error_message
 * @property Carbon $attempted_at
 */
class WebhookDeliveryAttempt extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'delivery_id',
        'number',
        'status',
        'http_status',
        'duration_ms',
        'error_message',
        'attempted_at',
    ];

    /**
     * @return BelongsTo<WebhookDelivery, $this>
     */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(WebhookDelivery::class, 'delivery_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delivery_id' => 'integer',
            'number' => 'integer',
            'http_status' => 'integer',
            'duration_ms' => 'integer',
            'attempted_at' => 'datetime',
        ];
    }
}
