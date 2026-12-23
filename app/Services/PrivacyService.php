<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Jobs\GenerateUserExportJob;
use App\Models\AccountDeletion;
use App\Models\AiConversationMessage;
use App\Models\AiResponseCache;
use App\Models\AiRun;
use App\Models\AuditEvent;
use App\Models\LegalAcceptance;
use App\Models\OauthIdentity;
use App\Models\Passkey;
use App\Models\RecoveryCode;
use App\Models\SignInEvent;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\Upload;
use App\Models\User;
use App\Models\UserExport;
use App\Models\UserNotification;
use App\Models\UserTotpCredential;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Api\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PrivacyService
{
    public function __construct(private readonly AuditService $audit) {}

    public function requestExport(User $user): UserExport
    {
        $cooldownHours = max(1, (int) config('vibekit.privacy.export_cooldown_hours', 24));
        $recent = UserExport::query()
            ->where('user_id', $user->id)
            ->where('created_at', '>=', now()->subHours($cooldownHours))
            ->exists();

        if ($recent) {
            throw new ApiException(
                429,
                'export_rate_limited',
                "Only one personal data export per {$cooldownHours} hours is permitted.",
                headers: ['Retry-After' => (string) ($cooldownHours * 3600)],
            );
        }

        $export = UserExport::query()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'disk' => 'local',
        ]);

        GenerateUserExportJob::dispatch($export->id);

        $this->audit->record(
            action: 'privacy.export.requested',
            outcome: 'success',
            actor: $user,
            subjectType: 'user_export',
            subjectId: (string) $export->id,
        );

        return $export;
    }

    public function generateExport(UserExport $export): UserExport
    {
        if ($export->status !== 'pending') {
            return $export;
        }

        $user = $export->user;
        if ($user === null) {
            $export->forceFill(['status' => 'failed'])->save();

            return $export;
        }

        // Strict schema ownership allowlist: never export secrets, password hashes, or internal notes
        $payload = [
            'exported_at' => now()->toIso8601String(),
            'profile' => [
                'id' => (string) $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'email_verified_at' => $user->email_verified_at !== null
                    ? Carbon::parse($user->email_verified_at)->toIso8601String()
                    : null,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'legal_acceptances' => LegalAcceptance::query()
                ->where('user_id', $user->id)
                ->get(['document_version_id', 'accepted_at'])
                ->toArray(),
            'tickets' => SupportTicket::query()
                ->where('user_id', $user->id)
                ->with(['messages' => fn ($q) => $q->where('is_internal', false)->select(['id', 'ticket_id', 'body', 'created_at'])])
                ->get(['id', 'subject', 'status', 'priority', 'created_at'])
                ->toArray(),
            'notifications' => UserNotification::query()
                ->where('user_id', $user->id)
                ->get(['id', 'type', 'title', 'body', 'read_at', 'created_at'])
                ->toArray(),
            'webhooks' => WebhookEndpoint::query()
                ->where('user_id', $user->id)
                ->get(['id', 'url', 'subscribed_events', 'enabled', 'created_at'])
                ->toArray(),
            'ai_runs' => AiRun::query()
                ->where('user_id', $user->id)
                ->get(['id', 'prompt_id', 'status', 'input_text', 'result', 'model', 'created_at'])
                ->toArray(),
        ];

        $objectKey = "exports/{$user->id}/export-{$export->id}.json";
        Storage::disk($export->disk)->put($objectKey, (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        $export->forceFill([
            'status' => 'ready',
            'object_key' => $objectKey,
            'expires_at' => now()->addHours(24),
            'completed_at' => now(),
        ])->save();

        return $export->refresh();
    }

    public function requestDeletion(User $user, string $confirmation): AccountDeletion
    {
        if ($confirmation !== 'DELETE') {
            throw new ApiException(422, 'validation_failed', 'Confirmation must equal DELETE.');
        }

        $deletion = DB::transaction(function () use ($user): AccountDeletion {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($locked->role === UserRole::Admin->value && $locked->isActive()) {
                $otherAdmin = User::query()
                    ->where('role', UserRole::Admin->value)
                    ->where('status', 'active')
                    ->whereNull('deleted_at')
                    ->where('id', '!=', $locked->id)
                    ->lockForUpdate()
                    ->first(['id']);

                if ($otherAdmin === null) {
                    throw new ApiException(409, 'last_admin_protected', 'Cannot delete the last active admin account.');
                }
            }

            $locked->forceFill([
                'status' => 'deletion_pending',
                'deleted_at' => now(),
            ])->save();

            $locked->revokeAllSessionsAndTokens();

            WebhookDelivery::query()
                ->where('user_id', $locked->id)
                ->whereIn('status', ['pending', 'delivering'])
                ->update(['status' => 'cancelled']);

            AiResponseCache::query()->where('user_id', $locked->id)->delete();

            $deletion = AccountDeletion::query()->updateOrCreate(
                ['user_id' => $locked->id],
                [
                    'status' => 'grace',
                    'requested_at' => now(),
                    'purge_after' => now()->addDays(max(1, (int) config('vibekit.privacy.deletion_grace_days', 14))),
                    'purged_at' => null,
                    'recovered_at' => null,
                ],
            );

            $this->audit->record(
                action: 'account.deletion.requested',
                outcome: 'success',
                actor: $locked,
                subjectType: 'user',
                subjectId: (string) $locked->id,
                metadata: ['purge_after' => $deletion->purge_after->toIso8601String()],
            );

            return $deletion;
        });

        return $deletion;
    }

    public function recoverDeletion(User $admin, User $target, string $reason): AccountDeletion
    {
        return DB::transaction(function () use ($admin, $target, $reason): AccountDeletion {
            $deletion = AccountDeletion::query()
                ->where('user_id', $target->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($deletion->status !== 'grace') {
                throw new ApiException(409, 'recovery_unavailable', 'Account cannot be recovered after purge.');
            }

            $target->forceFill([
                'status' => 'active',
                'deleted_at' => null,
            ])->save();

            $deletion->forceFill([
                'status' => 'cancelled',
                'recovered_at' => now(),
            ])->save();

            $this->audit->record(
                action: 'account.deletion.recovered',
                outcome: 'success',
                actor: $admin,
                subjectType: 'user',
                subjectId: (string) $target->id,
                reason: $reason,
            );

            return $deletion->refresh();
        });
    }

    public function purge(AccountDeletion $deletion): void
    {
        DB::transaction(function () use ($deletion): void {
            /** @var AccountDeletion|null $locked */
            $locked = AccountDeletion::query()->whereKey($deletion->id)->lockForUpdate()->first();
            if ($locked === null || $locked->status !== 'grace' || $locked->purge_after->isFuture()) {
                return;
            }

            $user = User::withTrashed()->whereKey($locked->user_id)->lockForUpdate()->first();
            if ($user === null) {
                return;
            }

            // Delete user's stored upload & export blobs
            foreach (Upload::query()->where('owner_id', $user->id)->get() as $upload) {
                Storage::disk($upload->disk)->delete($upload->object_key);
                $upload->delete();
            }

            foreach (UserExport::query()->where('user_id', $user->id)->get() as $export) {
                if ($export->object_key !== null) {
                    Storage::disk($export->disk)->delete($export->object_key);
                }
                $export->delete();
            }

            // Redact retained audit events
            AuditEvent::query()
                ->where('actor_id', $user->id)
                ->update(['actor_ref' => 'redacted-user:'.$user->id]);

            // Purge/anonymize secondary PII tables
            AiConversationMessage::query()->where('user_id', $user->id)->delete();
            AiRun::query()->where('user_id', $user->id)->update([
                'input_text' => '[redacted]',
                'result' => null,
                'conversation_id' => null,
            ]);
            SupportTicket::query()->where('user_id', $user->id)->update([
                'subject' => '[deleted]',
            ]);
            SupportMessage::query()->where('sender_id', $user->id)->update([
                'body' => '[deleted]',
            ]);
            SignInEvent::query()->where('user_id', $user->id)->update([
                'ip_address' => null,
                'device' => null,
                'browser' => null,
            ]);
            OauthIdentity::query()->where('user_id', $user->id)->delete();
            WebhookEndpoint::query()->where('user_id', $user->id)->delete();
            UserNotification::query()->where('user_id', $user->id)->delete();
            UserTotpCredential::query()->where('user_id', $user->id)->delete();
            RecoveryCode::query()->where('user_id', $user->id)->delete();
            Passkey::query()->where('user_id', $user->id)->delete();
            // make:module adds new modules above this line.

            $locked->forceFill([
                'status' => 'purged',
                'purged_at' => now(),
            ])->save();

            $user->forceFill([
                'name' => 'Deleted User',
                'email' => "deleted-{$user->id}@deleted.invalid",
                'email_normalized' => "deleted-{$user->id}@deleted.invalid",
                'password' => null,
                'status' => 'deletion_pending',
                'deleted_at' => now(),
            ])->save();
        });
    }
}
