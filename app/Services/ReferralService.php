<?php

namespace App\Services;

use App\Mail\TemplatedNotificationMail;
use App\Models\DomainEvent;
use App\Models\ReferralCode;
use App\Models\ReferralConversion;
use App\Models\ReferralInvite;
use App\Models\ReferralRewardLedger;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class ReferralService
{
    public const CODE_COOKIE = 'vibekit_ref';

    public const INVITE_COOKIE = 'vibekit_invite';

    public function __construct(
        private readonly RuntimeSettingsService $settings,
        private readonly NotificationService $notifications,
        private readonly AuditService $audit,
        private readonly WebhookService $webhooks,
    ) {}

    public function ensureEnabled(): void
    {
        if (! $this->settings->flag('flag_referrals_enabled')) {
            throw new ApiException(403, 'feature_disabled', 'Referrals are currently disabled.');
        }
    }

    public function getOrCreateCode(User $user): ReferralCode
    {
        $this->ensureEnabled();

        return ReferralCode::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['code' => strtoupper(Str::random(10))],
        );
    }

    public function recordClick(string $code): ?ReferralCode
    {
        if (! $this->settings->flag('flag_referrals_enabled')) {
            return null;
        }

        $record = ReferralCode::query()->where('code', strtoupper(trim($code)))->first();
        if ($record !== null) {
            $record->increment('clicks_count');
        }

        return $record;
    }

    public function sendInvite(User $referrer, string $email): ?ReferralInvite
    {
        $this->ensureEnabled();

        $normalized = User::normalizeEmail($email);
        if ($normalized === $referrer->email_normalized) {
            return null;
        }

        if (User::query()->where('email_normalized', $normalized)->exists()) {
            return null;
        }

        $rawToken = Str::random(40);
        $invite = ReferralInvite::query()->create([
            'referrer_id' => $referrer->id,
            'email_normalized' => $normalized,
            'email_masked' => $this->maskEmail($normalized),
            'token_hash' => hash('sha256', $rawToken),
            'status' => 'pending',
            'expires_at' => now()->addDays(7),
        ]);

        $inviteUrl = url('/referrals/invite/'.$rawToken);
        Mail::to($normalized)->send(new TemplatedNotificationMail(
            titleText: $referrer->name.' invited you to join',
            bodyText: 'You have been invited to create an account. Use the link below before it expires.',
            actionUrl: $inviteUrl,
        ));

        $this->audit->record(
            action: 'referral.invite.sent',
            outcome: 'success',
            actor: $referrer,
            subjectType: 'referral_invite',
            subjectId: (string) $invite->id,
        );

        return $invite;
    }

    public function attributeSignup(User $referredUser, ?string $code = null, ?string $inviteToken = null): ?ReferralConversion
    {
        if (! $this->settings->flag('flag_referrals_enabled')) {
            return null;
        }

        $existing = ReferralConversion::query()->where('referred_user_id', $referredUser->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($referredUser, $code, $inviteToken): ?ReferralConversion {
            $referrerId = null;
            $inviteId = null;
            $source = null;

            if (is_string($inviteToken) && $inviteToken !== '') {
                $invite = ReferralInvite::query()
                    ->where('token_hash', hash('sha256', $inviteToken))
                    ->lockForUpdate()
                    ->first();

                if ($invite !== null && $invite->status === 'pending' && $invite->expires_at->isFuture()) {
                    $referrerId = $invite->referrer_id;
                    $inviteId = $invite->id;
                    $source = 'invite';

                    $invite->forceFill([
                        'status' => 'accepted',
                        'accepted_user_id' => $referredUser->id,
                        'accepted_at' => now(),
                    ])->save();
                }
            }

            if ($referrerId === null && is_string($code) && $code !== '') {
                $codeRecord = ReferralCode::query()->where('code', strtoupper(trim($code)))->first();
                if ($codeRecord !== null) {
                    $referrerId = $codeRecord->user_id;
                    $source = 'link';
                }
            }

            if ($referrerId === null || $referrerId === $referredUser->id) {
                return null;
            }

            return ReferralConversion::query()->create([
                'referrer_id' => $referrerId,
                'referred_user_id' => $referredUser->id,
                'invite_id' => $inviteId,
                'source' => $source,
                'status' => 'signed_up',
            ]);
        });
    }

    public function qualifyIfEligible(User $referredUser): ?ReferralConversion
    {
        if (! $referredUser->hasVerifiedEmail() || ! $referredUser->isActive()) {
            return null;
        }

        $conversion = ReferralConversion::query()->where('referred_user_id', $referredUser->id)->first();
        if ($conversion === null || $conversion->status !== 'signed_up') {
            return $conversion;
        }

        // Simple burst abuse check: >5 signups for same referrer within 1 hour
        $recentCount = ReferralConversion::query()
            ->where('referrer_id', $conversion->referrer_id)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($recentCount > 5) {
            $conversion->forceFill([
                'status' => 'flagged',
                'abuse_reason' => 'High signup velocity detected.',
            ])->save();

            return $conversion;
        }

        DB::transaction(function () use ($conversion): void {
            $conversion->forceFill([
                'status' => 'qualified',
                'qualified_at' => now(),
            ])->save();

            $domainEvent = DomainEvent::query()->create([
                'event_type' => 'referral.qualified',
                'aggregate_type' => 'referral_conversion',
                'aggregate_id' => (string) $conversion->id,
                'payload' => [
                    'conversion_id' => $conversion->id,
                    'status' => 'qualified',
                ],
                'occurred_at' => now(),
            ]);

            if ($conversion->referrer !== null) {
                $this->webhooks->enqueueForOwner($conversion->referrer, 'referral.qualified', [
                    'conversion_id' => $conversion->id,
                    'status' => 'qualified',
                ], $domainEvent->id);

                $this->notifications->notify(
                    user: $conversion->referrer,
                    type: 'referral.qualified',
                    title: 'Referral qualified',
                    body: 'A user you referred has verified their account and qualified.',
                    idempotencyKey: 'referral-qualified-'.$conversion->id,
                );
            }
        });

        return $conversion->refresh();
    }

    public function review(User $admin, ReferralConversion $conversion, string $decision, string $reason, int $amountCents = 1000): ReferralConversion
    {
        return DB::transaction(function () use ($admin, $conversion, $decision, $reason, $amountCents): ReferralConversion {
            /** @var ReferralConversion $locked */
            $locked = ReferralConversion::query()->whereKey($conversion->id)->lockForUpdate()->firstOrFail();

            if ($decision === 'approve') {
                if (! in_array($locked->status, ['signed_up', 'flagged'], true)) {
                    throw new ApiException(409, 'invalid_referral_transition', 'Conversion cannot be approved from its current state.');
                }

                $locked->forceFill([
                    'status' => 'qualified',
                    'qualified_at' => $locked->qualified_at ?? now(),
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                    'review_reason' => $reason,
                ])->save();
            } elseif ($decision === 'reject') {
                if ($locked->status === 'rewarded') {
                    throw new ApiException(409, 'invalid_referral_transition', 'Rewarded conversions cannot be rejected.');
                }

                $locked->forceFill([
                    'status' => 'rejected',
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                    'review_reason' => $reason,
                ])->save();
            } elseif ($decision === 'reward') {
                if ($locked->status !== 'qualified' || ReferralRewardLedger::query()->where('conversion_id', $locked->id)->exists()) {
                    throw new ApiException(409, 'invalid_referral_transition', 'Conversion must be qualified and not yet rewarded.');
                }

                ReferralRewardLedger::query()->create([
                    'conversion_id' => $locked->id,
                    'referrer_id' => $locked->referrer_id,
                    'amount_cents' => $amountCents,
                    'currency' => 'USD',
                    'reason' => $reason,
                    'granted_by' => $admin->id,
                ]);

                $locked->forceFill([
                    'status' => 'rewarded',
                    'rewarded_at' => now(),
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                    'review_reason' => $reason,
                ])->save();

                $domainEvent = DomainEvent::query()->create([
                    'event_type' => 'referral.rewarded',
                    'aggregate_type' => 'referral_conversion',
                    'aggregate_id' => (string) $locked->id,
                    'payload' => [
                        'conversion_id' => $locked->id,
                        'status' => 'rewarded',
                    ],
                    'occurred_at' => now(),
                ]);

                if ($locked->referrer !== null) {
                    $this->webhooks->enqueueForOwner($locked->referrer, 'referral.rewarded', [
                        'conversion_id' => $locked->id,
                        'status' => 'rewarded',
                        'amount_cents' => $amountCents,
                        'currency' => 'USD',
                    ], $domainEvent->id);
                }
            }

            $this->audit->record(
                action: "admin.referral.{$decision}",
                outcome: 'success',
                actor: $admin,
                subjectType: 'referral_conversion',
                subjectId: (string) $locked->id,
                reason: $reason,
            );

            return $locked->refresh();
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function leaderboard(?Carbon $from = null, ?Carbon $to = null): array
    {
        $codes = ReferralCode::query()->orderByDesc('clicks_count')->limit(50)->get();
        $rows = [];

        foreach ($codes as $code) {
            $convQuery = ReferralConversion::query()->where('referrer_id', $code->user_id);
            if ($from !== null) {
                $convQuery->where('created_at', '>=', $from);
            }
            if ($to !== null) {
                $convQuery->where('created_at', '<=', $to);
            }

            $conversions = $convQuery->get();

            $rows[] = [
                'referrer_id' => (string) $code->user_id,
                'clicks' => $code->clicks_count,
                'signups' => $conversions->count(),
                'qualified' => $conversions->whereIn('status', ['qualified', 'rewarded'])->count(),
                'rewarded' => $conversions->where('status', 'rewarded')->count(),
            ];
        }

        return $rows;
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        $local = $parts[0];
        $domain = $parts[1] ?? '';
        $prefix = mb_substr($local, 0, 1, 'UTF-8');

        return $prefix.'***@'.$domain;
    }
}
