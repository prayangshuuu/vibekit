<?php

namespace App\Filament\Concerns;

use App\Enums\Module;
use App\Http\Middleware\EnsureModuleEnabled;
use Filament\Panel;

/**
 * Hides an admin resource and closes its pages while its module is off.
 */
trait BelongsToModule
{
    abstract protected static function module(): Module;

    public static function canAccess(): bool
    {
        return self::module()->isOn() && parent::canAccess();
    }

    /**
     * @return list<string>
     */
    public static function getRouteMiddleware(Panel $panel): array
    {
        return [EnsureModuleEnabled::class.':'.self::module()->value];
    }
}
