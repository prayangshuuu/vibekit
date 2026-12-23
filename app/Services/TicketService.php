<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\DomainEvent;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\Upload;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketService
{
    public function __construct(
        private readonly RuntimeSettingsService $settings,
        private readonly NotificationService $notifications,
        private readonly AuditService $audit,
        private readonly WebhookService $webhooks,
    ) {}

    /**
     * @param  list<int>  $uploadIds
     */
    public function create(User $owner, string $subject, string $body, string $priority = 'normal', array $uploadIds = []): SupportTicket
    {
        if (! $this->settings->flag('flag_tickets_enabled')) {
            throw new ApiException(403, 'feature_disabled', 'Support tickets are currently disabled.');
        }

        $uploads = $this->validateReadyTicketUploads($owner, $uploadIds);

        return DB::transaction(function () use ($owner, $subject, $body, $priority, $uploads): SupportTicket {
            $ticket = SupportTicket::query()->create([
                'user_id' => $owner->id,
                'subject' => trim($subject),
                'status' => 'open',
                'priority' => $priority,
                'last_reply_at' => now(),
            ]);

            $message = SupportMessage::query()->create([
                'ticket_id' => $ticket->id,
                'sender_id' => $owner->id,
                'body' => trim($body),
                'is_internal' => false,
            ]);

            if ($uploads !== []) {
                $message->uploads()->attach(array_map(fn (Upload $u): int => $u->id, $uploads));
            }

            $domainEvent = $this->recordDomainEvent('support.ticket_created', 'support_ticket', (string) $ticket->id, [
                'ticket_id' => $ticket->id,
                'user_id' => $owner->id,
                'priority' => $priority,
            ]);

            $this->webhooks->enqueueForOwner($owner, 'ticket.created', [
                'ticket_id' => $ticket->id,
                'user_id' => $owner->id,
                'subject' => $ticket->subject,
                'priority' => $priority,
            ], $domainEvent->id);

            $this->audit->record(
                action: 'support.ticket.created',
                outcome: 'success',
                actor: $owner,
                subjectType: 'support_ticket',
                subjectId: (string) $ticket->id,
            );

            return $ticket->refresh();
        });
    }

    /**
     * @param  list<int>  $uploadIds
     */
    public function reply(User $actor, SupportTicket $ticket, string $body, bool $isInternal = false, array $uploadIds = []): SupportMessage
    {
        if ($isInternal && ! $actor->isAdmin()) {
            throw new ApiException(403, 'forbidden', 'Only admins can post internal notes.');
        }

        if ($ticket->status === 'closed' && ! $actor->isAdmin()) {
            throw new ApiException(409, 'ticket_closed', 'Closed tickets cannot receive new replies.');
        }

        $uploads = $this->validateReadyTicketUploads($actor, $uploadIds);

        return DB::transaction(function () use ($actor, $ticket, $body, $isInternal, $uploads): SupportMessage {
            $message = SupportMessage::query()->create([
                'ticket_id' => $ticket->id,
                'sender_id' => $actor->id,
                'body' => trim($body),
                'is_internal' => $isInternal,
            ]);

            if ($uploads !== []) {
                $message->uploads()->attach(array_map(fn (Upload $u): int => $u->id, $uploads));
            }

            $ticket->forceFill(['last_reply_at' => now()])->save();

            if (! $isInternal) {
                $domainEvent = $this->recordDomainEvent('support.ticket_replied', 'support_ticket', (string) $ticket->id, [
                    'ticket_id' => $ticket->id,
                    'message_id' => $message->id,
                    'sender_id' => $actor->id,
                ]);

                if ($ticket->user !== null) {
                    $this->webhooks->enqueueForOwner($ticket->user, 'ticket.replied', [
                        'ticket_id' => $ticket->id,
                        'message_id' => $message->id,
                        'sender_id' => $actor->id,
                    ], $domainEvent->id);
                }

                if ($actor->id !== $ticket->user_id && $ticket->user !== null) {
                    $this->notifications->notify(
                        user: $ticket->user,
                        type: 'support.reply',
                        title: 'Update on ticket: '.$ticket->subject,
                        body: 'Support replied to your ticket.',
                        actionUrl: '/tickets/'.$ticket->id,
                        idempotencyKey: 'ticket-reply-'.$message->id,
                    );
                }
            }

            return $message->refresh();
        });
    }

    public function close(User $actor, SupportTicket $ticket): SupportTicket
    {
        if ($ticket->status === 'closed') {
            return $ticket;
        }

        DB::transaction(function () use ($actor, $ticket): void {
            $ticket->forceFill([
                'status' => 'closed',
                'closed_at' => now(),
            ])->save();

            $domainEvent = $this->recordDomainEvent('support.ticket_closed', 'support_ticket', (string) $ticket->id, [
                'ticket_id' => $ticket->id,
                'closed_by' => $actor->id,
            ]);

            if ($ticket->user !== null) {
                $this->webhooks->enqueueForOwner($ticket->user, 'ticket.closed', [
                    'ticket_id' => $ticket->id,
                    'closed_by' => $actor->id,
                ], $domainEvent->id);
            }

            $this->audit->record(
                action: 'support.ticket.closed',
                outcome: 'success',
                actor: $actor,
                subjectType: 'support_ticket',
                subjectId: (string) $ticket->id,
            );
        });

        return $ticket->refresh();
    }

    public function adminUpdate(User $admin, SupportTicket $ticket, ?string $status, ?string $priority, ?int $assignedAdminId, bool $clearAssignee = false): SupportTicket
    {
        $updates = [];

        if ($status !== null) {
            $updates['status'] = $status;
            $updates['closed_at'] = $status === 'closed' ? ($ticket->closed_at ?? now()) : null;
        }

        if ($priority !== null) {
            $updates['priority'] = $priority;
        }

        if ($clearAssignee) {
            $updates['assigned_admin_id'] = null;
        } elseif ($assignedAdminId !== null) {
            $assignee = User::query()
                ->whereKey($assignedAdminId)
                ->where('role', UserRole::Admin->value)
                ->where('status', 'active')
                ->first();

            if ($assignee === null) {
                throw ValidationException::withMessages(['assigned_admin_id' => ['Assignee must be an active admin.']]);
            }

            $updates['assigned_admin_id'] = $assignee->id;
        }

        if ($updates !== []) {
            DB::transaction(function () use ($admin, $ticket, $updates): void {
                $ticket->forceFill($updates)->save();

                $this->recordDomainEvent('support.ticket_updated', 'support_ticket', (string) $ticket->id, [
                    'ticket_id' => $ticket->id,
                    'status' => $ticket->status,
                    'priority' => $ticket->priority,
                ]);

                $this->audit->record(
                    action: 'support.ticket.updated',
                    outcome: 'success',
                    actor: $admin,
                    subjectType: 'support_ticket',
                    subjectId: (string) $ticket->id,
                    metadata: $updates,
                );
            });
        }

        return $ticket->refresh();
    }

    /**
     * @param  list<int>  $uploadIds
     * @return list<Upload>
     */
    private function validateReadyTicketUploads(User $actor, array $uploadIds): array
    {
        $uploads = [];

        foreach ($uploadIds as $id) {
            $upload = Upload::query()->find($id);
            if (
                $upload === null
                || ($upload->owner_id !== $actor->id && ! $actor->isAdmin())
                || $upload->purpose !== 'ticket'
                || $upload->status !== 'ready'
            ) {
                throw ValidationException::withMessages([
                    'upload_ids' => ['Each attachment must be a ready ticket upload owned by you.'],
                ]);
            }
            $uploads[] = $upload;
        }

        return $uploads;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordDomainEvent(string $eventType, string $aggregateType, string $aggregateId, array $payload): DomainEvent
    {
        return DomainEvent::query()->create([
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'payload' => $payload,
            'occurred_at' => now(),
        ]);
    }
}
