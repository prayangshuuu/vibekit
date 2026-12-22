<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property array<string, mixed>|null $value_jsonb
 */
class AppSetting extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'value_jsonb',
        'value_ciphertext',
        'key_version',
        'updated_by',
        'revision',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value_jsonb' => 'array',
            'revision' => 'integer',
        ];
    }
}
