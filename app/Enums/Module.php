<?php

namespace App\Enums;

use App\Services\RuntimeSettingsService;

/**
 * A part of the app that admins can switch off in App settings. While it is off, its pages, API routes and menu items are gone.
 */
enum Module: string
{
    case Tickets = 'tickets';
    case Referrals = 'referrals';
    case Ai = 'ai';
    case Registrations = 'registrations';

    public function isOn(): bool
    {
        return app(RuntimeSettingsService::class)->flag("flag_{$this->value}_enabled");
    }

    /**
     * @return array<string, bool>
     */
    public static function states(): array
    {
        return array_combine(
            array_column(self::cases(), 'value'),
            array_map(static fn (self $module): bool => $module->isOn(), self::cases()),
        );
    }

    /**
     * Prefixes of notification types that belong to a module that is off.
     *
     * @return list<string>
     */
    public static function hiddenNotificationPrefixes(): array
    {
        return array_keys(array_filter(
            ['support.' => self::Tickets, 'referral.' => self::Referrals, 'ai.' => self::Ai],
            static fn (self $module): bool => ! $module->isOn(),
        ));
    }
}
