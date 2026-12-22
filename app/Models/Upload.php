<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $owner_id
 * @property string $purpose
 * @property string $disk
 * @property string $object_key
 * @property string|null $file_name
 * @property string $detected_mime
 * @property int $byte_size
 * @property string $sha256
 * @property string $status
 * @property Carbon|null $expires_at
 * @property Carbon|null $scan_completed_at
 */
class Upload extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'owner_id',
        'purpose',
        'disk',
        'object_key',
        'file_name',
        'detected_mime',
        'byte_size',
        'sha256',
        'status',
        'expires_at',
        'scan_completed_at',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'byte_size' => 'integer',
            'expires_at' => 'datetime',
            'scan_completed_at' => 'datetime',
        ];
    }
}
