<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $scope
 * @property Carbon $budget_date
 * @property int $tokens_reserved
 * @property int $tokens_used
 * @property int $daily_limit
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AiTokenBudget extends Model
{
    protected $fillable = [
        'scope',
        'budget_date',
        'tokens_reserved',
        'tokens_used',
        'daily_limit',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'budget_date' => 'date',
            'tokens_reserved' => 'integer',
            'tokens_used' => 'integer',
            'daily_limit' => 'integer',
        ];
    }
}
