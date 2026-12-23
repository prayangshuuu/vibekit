<?php

namespace App\Support;

use App\Models\AuditEvent;
use App\Models\User;

/**
 * Demo accounts on a public site. Anyone can sign in as the demo admin, who has every right of a real admin.
 * The demo:reset command undoes what visitors changed.
 */
final class PublicDemo
{
    public static function isEnabled(): bool
    {
        return (bool) config('vibekit.demo.public_login', false);
    }

    /** @return list<string> */
    public static function emails(): array
    {
        return [(string) config('vibekit.demo.user_email'), (string) config('vibekit.demo.admin_email')];
    }

    /** Strangers share these accounts, so they must not see each other's IP addresses. */
    public static function isShared(User $user): bool
    {
        return self::isEnabled() && in_array($user->email_normalized, self::emails(), true);
    }

    /**
     * Admins created with vibekit:provision-admin. Only someone with access to the server can run it,
     * while any visitor can make other accounts an admin.
     *
     * @return list<int>
     */
    public static function ownerIds(): array
    {
        return array_values(AuditEvent::query()
            ->where('action', 'admin.provisioned')->where('outcome', 'success')->whereNull('actor_id')
            ->pluck('subject_id')->map(static fn (mixed $id): int => (int) $id)->all());
    }
}
