<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    public const DEFAULT_CODE = 'free';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'entitlements',
        'enabled',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entitlements' => 'array',
            'enabled' => 'boolean',
        ];
    }
}
