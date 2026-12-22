<?php

namespace App\Services;

use App\Jobs\SendNotificationEmailJob;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    /**
     * Send a notification respecting channel preferences unless marked as required.
     */
    public function notify(
        User $user,
        string $type,
        string $title,
        string $body,
        ?string $actionUrl = null,
        bool $isRequired = false,
        ?string $idempotencyKey = null,
    ): ?UserNotification {
        if ($idempotencyKey !== null) {
            $existing = UserNotification::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        [$inApp, $email] = $this->resolveChannels($user, $type, $isRequired);

        $notification = null;

        DB::transaction(function () use ($user, $type, $title, $body, $actionUrl, $isRequired, $idempotencyKey, $inApp, $email, &$notification): void {
            if ($inApp) {
                $notification = UserNotification::query()->create([
                    'user_id' => $user->id,
                    'type' => $type,
                    'title' => $title,
                    'body' => $body,
                    'action_url' => $actionUrl,
                    'is_required' => $isRequired,
                    'idempotency_key' => $idempotencyKey,
                ]);
            }

            if ($email) {
                SendNotificationEmailJob::dispatch($user->id, $title, $body, $actionUrl);
            }
        });

        return $notification;
    }

    /**
     * @return array{0: bool, 1: bool}
     */
    public function resolveChannels(User $user, string $type, bool $isRequired = false): array
    {
        if ($isRequired) {
            return [true, true];
        }

        $specific = NotificationPreference::query()
            ->where('user_id', $user->id)
            ->where('type', $type)
            ->first();

        if ($specific !== null) {
            return [$specific->in_app_enabled, $specific->email_enabled];
        }

        $global = NotificationPreference::query()
            ->where('user_id', $user->id)
            ->whereNull('type')
            ->first();

        if ($global !== null) {
            return [$global->in_app_enabled, $global->email_enabled];
        }

        return [true, true];
    }

    public function updatePreference(User $user, ?string $type, bool $inAppEnabled, bool $emailEnabled): NotificationPreference
    {
        return NotificationPreference::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'type' => $type !== null && trim($type) !== '' ? trim($type) : null,
            ],
            [
                'in_app_enabled' => $inAppEnabled,
                'email_enabled' => $emailEnabled,
            ],
        );
    }

    public function markRead(User $user, UserNotification $notification): UserNotification
    {
        if ($notification->user_id !== $user->id) {
            abort(404);
        }

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return $notification;
    }

    public function markAllRead(User $user): int
    {
        return UserNotification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
