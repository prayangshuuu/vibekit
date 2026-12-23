import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { apiFetch } from '@/lib/api';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { FormEvent, useCallback, useEffect, useState } from 'react';

interface WebhookItem {
    id: string;
    url: string;
    subscribed_events: string[];
    enabled: boolean;
}

interface DeliveryItem {
    id: string;
    event: string;
    status: string;
    attempt_count: number;
    created_at: string;
}

const EVENTS = ['ticket.created', 'ticket.replied', 'ticket.closed', 'referral.qualified', 'referral.rewarded'];

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Webhooks', href: '/developer/webhooks' },
];

export default function WebhooksPage() {
    const [endpoints, setEndpoints] = useState<WebhookItem[]>([]);
    const [deliveries, setDeliveries] = useState<DeliveryItem[]>([]);
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const [url, setUrl] = useState('');
    const [events, setEvents] = useState<string[]>(['ticket.created']);
    const [secret, setSecret] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [needsSudo, setNeedsSudo] = useState(false);

    const load = useCallback(async () => {
        const res = await apiFetch('/api/v1/webhooks');
        if (res.ok) {
            const json = (await res.json()) as { data: WebhookItem[] };
            setEndpoints(json.data);
        }
    }, []);

    const loadDeliveries = useCallback(async (id: string) => {
        const res = await apiFetch(`/api/v1/webhooks/${id}/deliveries`);
        if (res.ok) {
            const json = (await res.json()) as { data: DeliveryItem[] };
            setDeliveries(json.data);
        }
    }, []);

    useEffect(() => {
        void load();
    }, [load]);

    async function handleCreate(e: FormEvent) {
        e.preventDefault();
        setError(null);
        setNeedsSudo(false);
        const res = await apiFetch('/api/v1/webhooks', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ url, subscribed_events: events }),
        });

        if (!res.ok) {
            const err = (await res.json().catch(() => null)) as { error?: { code?: string; message?: string } } | null;
            if (err?.error?.code === 'sudo_required') setNeedsSudo(true);
            setError(err?.error?.message ?? 'Failed to create webhook endpoint.');
            return;
        }

        const json = (await res.json()) as { data: { signing_secret: string } };
        setSecret(json.data.signing_secret);
        setUrl('');
        await load();
    }

    async function handleDelete(id: string) {
        setError(null);
        setNeedsSudo(false);
        const res = await apiFetch(`/api/v1/webhooks/${id}`, { method: 'DELETE' });
        if (!res.ok) {
            const err = (await res.json().catch(() => null)) as { error?: { code?: string; message?: string } } | null;
            if (err?.error?.code === 'sudo_required') setNeedsSudo(true);
            setError(err?.error?.message ?? 'Failed to delete endpoint.');
            return;
        }
        await load();
    }

    async function handleRetry(endpointId: string, deliveryId: string) {
        setError(null);
        setNeedsSudo(false);
        const res = await apiFetch(`/api/v1/webhooks/${endpointId}/deliveries/${deliveryId}/retry`, { method: 'POST' });
        if (!res.ok) {
            const err = (await res.json().catch(() => null)) as { error?: { code?: string; message?: string } } | null;
            if (err?.error?.code === 'sudo_required') setNeedsSudo(true);
            setError(err?.error?.message ?? 'Failed to retry delivery.');
            return;
        }
        await loadDeliveries(endpointId);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Webhooks" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                {error && (
                    <div className="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">
                        {error}{' '}
                        {needsSudo && (
                            <Link href="/sudo" className="font-semibold underline">
                                Confirm sudo mode →
                            </Link>
                        )}
                    </div>
                )}

                {secret && (
                    <div className="rounded-md border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">
                        <div className="font-semibold">Signing secret (shown once):</div>
                        <code className="mt-2 block rounded bg-black/10 p-2 font-mono text-xs break-all">{secret}</code>
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle>Register Endpoint</CardTitle>
                            <CardDescription>HTTPS port 443 public endpoints only.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleCreate} className="space-y-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="webhook-url">HTTPS URL</Label>
                                    <Input
                                        id="webhook-url"
                                        type="url"
                                        placeholder="https://example.com/webhooks"
                                        value={url}
                                        onChange={(e) => setUrl(e.target.value)}
                                        required
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Subscribed Events</Label>
                                    <div className="space-y-1.5">
                                        {EVENTS.map((ev) => (
                                            <label key={ev} className="flex items-center gap-2 text-sm">
                                                <input
                                                    type="checkbox"
                                                    checked={events.includes(ev)}
                                                    onChange={() =>
                                                        setEvents((prev) => (prev.includes(ev) ? prev.filter((x) => x !== ev) : [...prev, ev]))
                                                    }
                                                />
                                                <span>{ev}</span>
                                            </label>
                                        ))}
                                    </div>
                                </div>
                                <Button type="submit" className="w-full">
                                    Create Endpoint
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle>Webhook Endpoints</CardTitle>
                            <CardDescription>Inspect delivery attempts and retry failed payloads.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {endpoints.length === 0 ? (
                                <p className="text-muted-foreground text-sm">No webhook endpoints registered.</p>
                            ) : (
                                <ul className="divide-y rounded-md border">
                                    {endpoints.map((ep) => (
                                        <li key={ep.id} className="flex items-center justify-between gap-4 p-3">
                                            <button
                                                type="button"
                                                className="text-left hover:underline"
                                                onClick={() => {
                                                    setSelectedId(ep.id);
                                                    void loadDeliveries(ep.id);
                                                }}
                                            >
                                                <div className="font-mono text-sm">{ep.url}</div>
                                                <div className="mt-1 flex flex-wrap gap-1">
                                                    {ep.subscribed_events.map((ev) => (
                                                        <Badge key={ev} variant="secondary">
                                                            {ev}
                                                        </Badge>
                                                    ))}
                                                </div>
                                            </button>
                                            <Button type="button" variant="destructive" size="sm" onClick={() => void handleDelete(ep.id)}>
                                                Delete
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            )}

                            {selectedId && (
                                <div className="space-y-2 rounded-md border p-4">
                                    <div className="text-sm font-semibold">Recent Deliveries (Endpoint #{selectedId})</div>
                                    {deliveries.length === 0 ? (
                                        <p className="text-muted-foreground text-xs">No deliveries yet.</p>
                                    ) : (
                                        <ul className="divide-y text-xs">
                                            {deliveries.map((d) => (
                                                <li key={d.id} className="flex items-center justify-between py-2">
                                                    <div>
                                                        <span className="font-medium">{d.event}</span> · {d.status} ({d.attempt_count} attempts)
                                                    </div>
                                                    {d.status === 'failed' && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => void handleRetry(selectedId, d.id)}
                                                        >
                                                            Retry
                                                        </Button>
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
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
