<?php

namespace App\Support;

use App\Models\AiRun;
use App\Models\AuditEvent;
use App\Models\KbDocument;
use App\Models\ReferralConversion;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Support\Api\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Demo accounts on a public site, where anyone can sign in as the demo admin.
 * That admin can open every page, but cannot change anything and only sees records of the demo accounts.
 */
final class PublicDemo
{
    /** Tables that signing in, browsing and signing out write to. */
    private const WRITABLE_TABLES = ['sessions', 'sign_in_events', 'cache', 'cache_locks'];

    /** Records that belong to a person, and the column that says to whom. */
    private const OWNER_COLUMNS = [
        User::class => 'id',
        SupportTicket::class => 'user_id',
        AuditEvent::class => 'actor_id',
        AiRun::class => 'user_id',
        WebhookDelivery::class => 'user_id',
        ReferralConversion::class => 'referrer_id',
        KbDocument::class => 'owner_id',
    ];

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

    public static function isDemoAdmin(): bool
    {
        // hasUser() does not load the user, so this is safe to call while the user is being loaded.
        if (! self::isEnabled() || ! Auth::guard('web')->hasUser()) {
            return false;
        }

        $user = Auth::guard('web')->user();

        return $user instanceof User && $user->email_normalized === config('vibekit.demo.admin_email');
    }

    public static function register(): void
    {
        DB::connection()->beforeExecuting(static function (string $query): void {
            if (preg_match('/^\s*(select|set|show|explain|pragma|savepoint|release|rollback)\b/i', $query) === 1 || ! self::isDemoAdmin()) {
                return;
            }

            $isAllowed = preg_match('/^\s*(?:insert\s+(?:or\s+)?(?:ignore\s+)?into|update|delete\s+from)\s+[`"]?(\w+)/i', $query, $match) === 1
                && in_array($match[1], self::WRITABLE_TABLES, true);

            if (! $isAllowed) {
                throw new ApiException(403, 'demo_read_only', 'The demo admin can look at everything but cannot change it.');
            }
        });

        foreach (self::OWNER_COLUMNS as $model => $column) {
            $model::addGlobalScope('public_demo', static function (Builder $query) use ($column): void {
                if (self::isDemoAdmin()) {
                    /** @var Builder<Model> $query */
                    $query->whereIn($query->qualifyColumn($column), static fn (QueryBuilder $ids) => $ids
                        ->from('users', 'demo_users')->select('demo_users.id')->whereIn('demo_users.email_normalized', self::emails()));
                }
            });
        }
    }
}
