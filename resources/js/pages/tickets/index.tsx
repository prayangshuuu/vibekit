import { ConfirmDialog } from '@/components/confirm-dialog';
import { DateTime } from '@/components/date-time';
import { ErrorNotice } from '@/components/error-notice';
import { FormField } from '@/components/form-field';
import { pagedPath, Pagination } from '@/components/pagination';
import { ResourceView } from '@/components/resource-view';
import { StatusBadge } from '@/components/status-badge';
import { SubmitButton } from '@/components/submit-button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { useApiAction } from '@/hooks/use-api-action';
import { useApiResource } from '@/hooks/use-api-resource';
import WorkspacePage from '@/layouts/workspace-page';
import { apiRequest } from '@/lib/api';
import { toast } from '@/lib/toast';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

interface TicketItem {
    id: string;
    subject: string;
    status: string;
    priority: string;
    last_reply_at: string | null;
}

interface TicketMessage {
    id: string;
    sender_id: string | null;
    body: string;
    created_at: string | null;
}

const TICKETS_PATH = '/api/v1/tickets';

function TicketThread({ ticket, onChange }: { ticket: TicketItem; onChange: () => Promise<void> }) {
    const { auth } = usePage<SharedData>().props;
    const [reply, setReply] = useState('');
    const path = `${TICKETS_PATH}/${ticket.id}`;
    const messages = useApiResource<TicketMessage[]>(`${path}/messages`);
    const { run, pending, error } = useApiAction();

    async function handleReply(event: FormEvent) {
        event.preventDefault();
        const result = await run('reply', () => apiRequest(`${path}/messages`, { method: 'POST', body: { body: reply } }));
        if (result.ok) {
            setReply('');
            await Promise.all([messages.reload(), onChange()]);
        }
    }

    async function handleClose() {
        const result = await run('close', () => apiRequest(`${path}/close`, { method: 'POST' }));
        if (result.ok) {
            toast('Ticket closed.', 'success');
            await onChange();
        }
    }

    return (
        <section aria-label={`Conversation: ${ticket.subject}`} className="bg-muted/30 space-y-4 border-t p-3">
            <ResourceView resource={messages} empty="No messages yet.">
                {(items) => (
                    <ol className="max-h-96 space-y-2 overflow-y-auto">
                        {items.map((message) => {
                            const mine = message.sender_id === String(auth.user?.id);

                            return (
                                <li key={message.id} className={cn('bg-background max-w-[85%] rounded-lg border p-3 text-sm', mine && 'ml-auto')}>
                                    <p className="text-muted-foreground mb-1 text-xs">
                                        <span className="text-foreground font-medium">{mine ? 'You' : 'Support'}</span> ·{' '}
                                        <DateTime value={message.created_at} fallback="Unknown time" />
                                    </p>
                                    <p className="break-words whitespace-pre-wrap">{message.body}</p>
                                </li>
                            );
                        })}
                    </ol>
                )}
            </ResourceView>
            <ErrorNotice error={error} />
            {ticket.status === 'closed' ? (
                <p className="text-muted-foreground text-sm">This ticket is closed.</p>
            ) : (
                <form onSubmit={(event) => void handleReply(event)} className="space-y-3">
                    <FormField id={`ticket-reply-${ticket.id}`} label="Your reply" error={error?.field('body')}>
                        {(control) => (
                            <Textarea {...control} rows={3} maxLength={10000} required value={reply} onChange={(e) => setReply(e.target.value)} />
                        )}
                    </FormField>
                    <div className="flex justify-between gap-2">
                        <ConfirmDialog
                            trigger="Close ticket"
                            title="Close this ticket?"
                            description="Close it once your question is resolved. You can open a new ticket at any time."
                            confirmLabel="Close"
                            destructive={false}
                            pending={pending === 'close'}
                            disabled={pending !== null}
                            onConfirm={() => void handleClose()}
                        />
                        <SubmitButton size="sm" pending={pending === 'reply'} disabled={pending !== null}>
                            Send reply
                        </SubmitButton>
                    </div>
                </form>
            )}
        </section>
    );
}

export default function TicketsIndex() {
    const [page, setPage] = useState(1);
    const [openId, setOpenId] = useState<string | null>(null);
    const [subject, setSubject] = useState('');
    const [priority, setPriority] = useState('normal');
    const [body, setBody] = useState('');
    const tickets = useApiResource<TicketItem[]>(pagedPath(TICKETS_PATH, page));
    const { run, pending, error } = useApiAction();

    async function handleCreate(event: FormEvent) {
        event.preventDefault();
        const result = await run('create', () => apiRequest<TicketItem>(TICKETS_PATH, { method: 'POST', body: { subject, priority, body } }));
        if (result.ok) {
            toast('Ticket submitted. We will notify you when support replies.', 'success');
            setSubject('');
            setPriority('normal');
            setBody('');
            setOpenId(result.data.data.id);
            if (page === 1) {
                await tickets.reload();
            } else {
                setPage(1);
            }
        }
    }

    return (
        <WorkspacePage title="Support Tickets" description="Ask for help and follow the conversation." href="/tickets">
            <div className="grid items-start gap-6 lg:grid-cols-3">
                <Card>
                    <CardHeader>
                        <CardTitle>New ticket</CardTitle>
                        <CardDescription>Include any error messages and what you expected.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={(event) => void handleCreate(event)} className="space-y-4">
                            <ErrorNotice error={error} />
                            <FormField id="ticket-subject" label="Subject" error={error?.field('subject')}>
                                {(control) => (
                                    <Input
                                        {...control}
                                        value={subject}
                                        onChange={(e) => setSubject(e.target.value)}
                                        minLength={3}
                                        maxLength={200}
                                        required
                                    />
                                )}
                            </FormField>
                            <FormField id="ticket-priority" label="Priority" error={error?.field('priority')}>
                                {(control) => (
                                    <NativeSelect {...control} value={priority} onChange={(e) => setPriority(e.target.value)}>
                                        <option value="low">Low</option>
                                        <option value="normal">Normal</option>
                                        <option value="high">High</option>
                                        <option value="urgent">Urgent</option>
                                    </NativeSelect>
                                )}
                            </FormField>
                            <FormField id="ticket-body" label="Message" error={error?.field('body')}>
                                {(control) => (
                                    <Textarea
                                        {...control}
                                        rows={5}
                                        maxLength={10000}
                                        required
                                        value={body}
                                        onChange={(e) => setBody(e.target.value)}
                                    />
                                )}
                            </FormField>
                            <SubmitButton pending={pending !== null} className="w-full">
                                Submit ticket
                            </SubmitButton>
                        </form>
                    </CardContent>
                </Card>

                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle>Your tickets</CardTitle>
                        <CardDescription>Select a ticket to read and reply.</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <ResourceView resource={tickets} empty="No support tickets yet.">
                            {(items) => (
                                <ul className="divide-y overflow-hidden rounded-md border">
                                    {items.map((ticket) => {
                                        const isOpen = openId === ticket.id;

                                        return (
                                            <li key={ticket.id}>
                                                <button
                                                    type="button"
                                                    aria-expanded={isOpen}
                                                    className="hover:bg-muted/50 focus-visible:ring-ring flex w-full flex-wrap items-center justify-between gap-2 p-3 text-left focus-visible:ring-2 focus-visible:outline-hidden focus-visible:ring-inset"
                                                    onClick={() => setOpenId(isOpen ? null : ticket.id)}
                                                >
                                                    <span className="min-w-0">
                                                        <span className="block font-medium break-words">{ticket.subject}</span>
                                                        <span className="text-muted-foreground block text-xs">
                                                            #{ticket.id} · Last reply: <DateTime value={ticket.last_reply_at} fallback="none yet" />
                                                        </span>
                                                    </span>
                                                    <span className="flex gap-2">
                                                        {ticket.priority !== 'normal' && <StatusBadge status={ticket.priority} />}
                                                        <StatusBadge status={ticket.status} />
                                                    </span>
                                                </button>
                                                {isOpen && <TicketThread ticket={ticket} onChange={tickets.reload} />}
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </ResourceView>
                        <Pagination meta={tickets.meta} label="Tickets" onChange={setPage} />
                    </CardContent>
                </Card>
            </div>
        </WorkspacePage>
    );
}
