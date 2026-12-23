import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { apiFetch } from '@/lib/api';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { FormEvent, useCallback, useEffect, useState } from 'react';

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
    created_at: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Support Tickets', href: '/tickets' },
];

export default function TicketsIndex() {
    const [tickets, setTickets] = useState<TicketItem[]>([]);
    const [selected, setSelected] = useState<TicketItem | null>(null);
    const [messages, setMessages] = useState<TicketMessage[]>([]);
    const [subject, setSubject] = useState('');
    const [priority, setPriority] = useState('normal');
    const [body, setBody] = useState('');
    const [replyBody, setReplyBody] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const loadTickets = useCallback(async () => {
        const res = await apiFetch('/api/v1/tickets');
        if (res.ok) {
            const json = (await res.json()) as { data: TicketItem[] };
            setTickets(json.data);
        } else {
            const err = (await res.json().catch(() => null)) as { error?: { message?: string } } | null;
            setError(err?.error?.message ?? 'Unable to load tickets.');
        }
    }, []);

    const loadMessages = useCallback(async (ticketId: string) => {
        const res = await apiFetch(`/api/v1/tickets/${ticketId}/messages`);
        if (res.ok) {
            const json = (await res.json()) as { data: TicketMessage[] };
            setMessages(json.data);
        }
    }, []);

    useEffect(() => {
        void loadTickets();
    }, [loadTickets]);

    async function handleCreate(e: FormEvent) {
        e.preventDefault();
        setBusy(true);
        setError(null);
        const res = await apiFetch('/api/v1/tickets', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ subject, priority, body }),
        });
        setBusy(false);

        if (!res.ok) {
            const err = (await res.json().catch(() => null)) as { error?: { message?: string } } | null;
            setError(err?.error?.message ?? 'Failed to create ticket.');
            return;
        }

        setSubject('');
        setBody('');
        await loadTickets();
    }

    async function handleReply(e: FormEvent) {
        e.preventDefault();
        if (!selected) return;
        setBusy(true);
        setError(null);
        const res = await apiFetch(`/api/v1/tickets/${selected.id}/messages`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ body: replyBody }),
        });
        setBusy(false);

        if (!res.ok) {
            const err = (await res.json().catch(() => null)) as { error?: { message?: string } } | null;
            setError(err?.error?.message ?? 'Failed to send reply.');
            return;
        }

        setReplyBody('');
        await loadMessages(selected.id);
    }

    async function handleClose(ticketId: string) {
        setBusy(true);
        const res = await apiFetch(`/api/v1/tickets/${ticketId}/close`, { method: 'POST' });
        setBusy(false);
        if (res.ok) {
            await loadTickets();
            if (selected?.id === ticketId) {
                setSelected({ ...selected, status: 'closed' });
            }
        }
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Support Tickets" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                {error && (
                    <div className="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">
                        {error}
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle>New Ticket</CardTitle>
                            <CardDescription>Open a support request.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleCreate} className="space-y-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="ticket-subject">Subject</Label>
                                    <Input id="ticket-subject" value={subject} onChange={(e) => setSubject(e.target.value)} required />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="ticket-priority">Priority</Label>
                                    <select
                                        id="ticket-priority"
                                        className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                                        value={priority}
                                        onChange={(e) => setPriority(e.target.value)}
                                    >
                                        <option value="low">Low</option>
                                        <option value="normal">Normal</option>
                                        <option value="high">High</option>
                                        <option value="urgent">Urgent</option>
                                    </select>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="ticket-body">Message</Label>
                                    <textarea
                                        id="ticket-body"
                                        rows={4}
                                        className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                                        value={body}
                                        onChange={(e) => setBody(e.target.value)}
                                        required
                                    />
                                </div>
                                <Button type="submit" disabled={busy} className="w-full">
                                    Submit Ticket
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle>Your Tickets</CardTitle>
                            <CardDescription>Select a ticket to view the conversation thread.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {tickets.length === 0 ? (
                                <p className="text-muted-foreground text-sm">No support tickets yet.</p>
                            ) : (
                                <ul className="divide-y rounded-md border">
                                    {tickets.map((t) => (
                                        <li key={t.id} className="flex items-center justify-between gap-4 p-3">
                                            <button
                                                type="button"
                                                className="text-left hover:underline"
                                                onClick={() => {
                                                    setSelected(t);
                                                    void loadMessages(t.id);
                                                }}
                                            >
                                                <div className="font-medium">{t.subject}</div>
                                                <div className="text-muted-foreground text-xs">#{t.id}</div>
                                            </button>
                                            <div className="flex items-center gap-2">
                                                <Badge variant="outline">{t.priority}</Badge>
                                                <Badge>{t.status}</Badge>
                                                {t.status !== 'closed' && (
                                                    <Button type="button" size="sm" variant="outline" onClick={() => void handleClose(t.id)}>
                                                        Close
                                                    </Button>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}

                            {selected && (
                                <div className="space-y-3 rounded-md border p-4">
                                    <div className="font-semibold">Thread: {selected.subject}</div>
                                    <div className="max-h-60 space-y-2 overflow-y-auto">
                                        {messages.map((m) => (
                                            <div key={m.id} className="bg-muted/50 rounded p-2 text-sm">
                                                <div>{m.body}</div>
                                                <div className="text-muted-foreground mt-1 text-xs">{m.created_at}</div>
                                            </div>
                                        ))}
                                    </div>
                                    {selected.status !== 'closed' && (
                                        <form onSubmit={handleReply} className="flex gap-2">
                                            <Input
                                                value={replyBody}
                                                onChange={(e) => setReplyBody(e.target.value)}
                                                placeholder="Write a reply..."
                                                required
                                            />
                                            <Button type="submit" disabled={busy}>
                                                Reply
                                            </Button>
                                        </form>
                                    )}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
