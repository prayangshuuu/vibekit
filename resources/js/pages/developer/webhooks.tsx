import { ConfirmDialog } from '@/components/confirm-dialog';
import { DateTime } from '@/components/date-time';
import { ErrorNotice } from '@/components/error-notice';
import { CheckboxGroup, FormField } from '@/components/form-field';
import { pagedPath, Pagination } from '@/components/pagination';
import { ResourceView } from '@/components/resource-view';
import { SecretNotice } from '@/components/secret-notice';
import { StatusBadge } from '@/components/status-badge';
import { SubmitButton } from '@/components/submit-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useApiAction } from '@/hooks/use-api-action';
import { useApiResource } from '@/hooks/use-api-resource';
import { useModules } from '@/hooks/use-modules';
import WorkspacePage from '@/layouts/workspace-page';
import { apiRequest } from '@/lib/api';
import { toast } from '@/lib/toast';
import { type FormEvent, useState } from 'react';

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
    created_at: string | null;
}

const WEBHOOKS_PATH = '/api/v1/webhooks';
const EVENTS = ['ticket.created', 'ticket.replied', 'ticket.closed', 'referral.qualified', 'referral.rewarded'] as const;

const hasActiveDelivery = (items: DeliveryItem[]) => items.some((item) => item.status === 'pending' || item.status === 'delivering');

function Deliveries({ endpoint }: { endpoint: WebhookItem }) {
    const [page, setPage] = useState(1);
    const path = `${WEBHOOKS_PATH}/${endpoint.id}/deliveries`;
    const deliveries = useApiResource<DeliveryItem[]>(pagedPath(path, page), { pollWhile: hasActiveDelivery, pollInterval: 5000 });
    const { run, pending, error } = useApiAction();

    async function handleRetry(delivery: DeliveryItem) {
        const result = await run(delivery.id, () => apiRequest(`${path}/${delivery.id}/retry`, { method: 'POST' }));
        if (result.ok) {
            await deliveries.reload();
        }
    }

    return (
        <section aria-label="Recent deliveries" className="bg-muted/30 space-y-3 border-t p-3">
            <h3 className="text-sm font-semibold">Recent deliveries</h3>
            <ErrorNotice error={error} />
            <ResourceView resource={deliveries} empty="No deliveries yet.">
                {(items) => (
                    <ul className="bg-background divide-y rounded-md border text-sm">
                        {items.map((delivery) => (
                            <li key={delivery.id} className="flex flex-wrap items-center justify-between gap-2 p-2.5">
                                <div>
                                    <p className="font-mono text-xs">{delivery.event}</p>
                                    <p className="text-muted-foreground mt-0.5 text-xs">
                                        <DateTime value={delivery.created_at} fallback="Unknown time" /> · Attempts: {delivery.attempt_count}
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    <StatusBadge status={delivery.status} />
                                    {delivery.status === 'failed' && endpoint.enabled && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={pending !== null}
                                            onClick={() => void handleRetry(delivery)}
                                        >
                                            {pending === delivery.id ? 'Retrying…' : 'Retry'}
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </ResourceView>
            <Pagination meta={deliveries.meta} label="Deliveries" onChange={setPage} />
        </section>
    );
}

/** Leaves out events of modules that are off, because they never happen. */
function useAvailableEvents(): (event: string) => boolean {
    const isOn = useModules();

    return (event) => isOn(event.startsWith('ticket.') ? 'tickets' : 'referrals');
}

export default function WebhooksPage() {
    const available = useAvailableEvents();
    const options = EVENTS.filter(available);
    const [openId, setOpenId] = useState<string | null>(null);
    const [url, setUrl] = useState('');
    const [events, setEvents] = useState<string[]>(options.slice(0, 1));
    const [secret, setSecret] = useState<string | null>(null);
    const endpoints = useApiResource<WebhookItem[]>(WEBHOOKS_PATH);
    const create = useApiAction();
    const manage = useApiAction();

    async function handleCreate(event: FormEvent) {
        event.preventDefault();
        const result = await create.run('create', () =>
            apiRequest<{ signing_secret: string }>(WEBHOOKS_PATH, { method: 'POST', body: { url, subscribed_events: events } }),
        );
        if (result.ok) {
            setSecret(result.data.data.signing_secret);
            setUrl('');
            await endpoints.reload();
        }
    }

    async function handleToggle(endpoint: WebhookItem) {
        const result = await manage.run(`toggle-${endpoint.id}`, () =>
            apiRequest(`${WEBHOOKS_PATH}/${endpoint.id}`, { method: 'PATCH', body: { enabled: !endpoint.enabled } }),
        );
        if (result.ok) {
            toast(endpoint.enabled ? 'Endpoint paused.' : 'Endpoint resumed.', 'success');
            await endpoints.reload();
        }
    }

    async function handleRotate(endpoint: WebhookItem) {
        const result = await manage.run(`rotate-${endpoint.id}`, () =>
            apiRequest<{ signing_secret: string }>(`${WEBHOOKS_PATH}/${endpoint.id}/rotate-secret`, { method: 'POST' }),
        );
        if (result.ok) {
            setSecret(result.data.data.signing_secret);
            window.scrollTo?.({ top: 0 });
        }
    }

    async function handleDelete(endpoint: WebhookItem) {
        const result = await manage.run(`delete-${endpoint.id}`, () => apiRequest(`${WEBHOOKS_PATH}/${endpoint.id}`, { method: 'DELETE' }));
        if (result.ok) {
            toast('Endpoint deleted.', 'success');
            await endpoints.reload();
        }
    }

    return (
        <WorkspacePage title="Webhooks" description="Send signed event notifications to your own services." href="/developer/webhooks">
            {secret && <SecretNotice title="Your signing secret" value={secret} onDismiss={() => setSecret(null)} />}

            <div className="grid items-start gap-6 lg:grid-cols-3">
                <Card>
                    <CardHeader>
                        <CardTitle>New endpoint</CardTitle>
                        <CardDescription>Must be a public HTTPS address on port 443.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={(event) => void handleCreate(event)} className="space-y-4">
                            <ErrorNotice error={create.error} />
                            <FormField id="webhook-url" label="URL" error={create.error?.field('url')}>
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="url"
                                        placeholder="https://example.com/webhooks"
                                        maxLength={2048}
                                        required
                                        value={url}
                                        onChange={(e) => setUrl(e.target.value)}
                                    />
                                )}
                            </FormField>
                            <CheckboxGroup
                                legend="Events"
                                options={options}
                                selected={events}
                                onChange={setEvents}
                                error={
                                    options.length === 0
                                        ? 'There are no events to send right now.'
                                        : events.length === 0
                                          ? 'Select at least one event.'
                                          : create.error?.field('subscribed_events')
                                }
                            />
                            <SubmitButton pending={create.pending !== null} disabled={events.length === 0} className="w-full">
                                Create endpoint
                            </SubmitButton>
                        </form>
                    </CardContent>
                </Card>

                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle>Your endpoints</CardTitle>
                        <CardDescription>Open an endpoint&apos;s deliveries to inspect or retry them.</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <ErrorNotice error={manage.error} />
                        <ResourceView resource={endpoints} empty="No webhook endpoints yet.">
                            {(items) => (
                                <ul className="divide-y overflow-hidden rounded-md border">
                                    {items.map((endpoint) => {
                                        const isOpen = openId === endpoint.id;
                                        const busy = manage.pending !== null;

                                        return (
                                            <li key={endpoint.id}>
                                                <div className="space-y-3 p-3">
                                                    <div className="flex items-start justify-between gap-3">
                                                        <p className="min-w-0 font-mono text-sm break-all">{endpoint.url}</p>
                                                        <StatusBadge status={endpoint.enabled ? 'enabled' : 'paused'} />
                                                    </div>
                                                    <div className="flex flex-wrap gap-1">
                                                        {endpoint.subscribed_events.filter(available).map((name) => (
                                                            <Badge key={name} variant="secondary" className="font-mono">
                                                                {name}
                                                            </Badge>
                                                        ))}
                                                    </div>
                                                    <div className="flex flex-wrap gap-2">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            aria-expanded={isOpen}
                                                            onClick={() => setOpenId(isOpen ? null : endpoint.id)}
                                                        >
                                                            {isOpen ? 'Hide deliveries' : 'Deliveries'}
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={busy}
                                                            onClick={() => void handleToggle(endpoint)}
                                                        >
                                                            {endpoint.enabled ? 'Pause' : 'Resume'}
                                                        </Button>
                                                        <ConfirmDialog
                                                            trigger="Rotate secret"
                                                            title="Rotate the signing secret?"
                                                            description="The current secret stops working immediately. Update your service with the new one to keep verifying events."
                                                            confirmLabel="Rotate"
                                                            destructive={false}
                                                            pending={manage.pending === `rotate-${endpoint.id}`}
                                                            disabled={busy}
                                                            onConfirm={() => void handleRotate(endpoint)}
                                                        />
                                                        <ConfirmDialog
                                                            trigger="Delete"
                                                            title="Delete this endpoint?"
                                                            description={`${endpoint.url} will stop receiving events, and pending deliveries will be cancelled.`}
                                                            confirmLabel="Delete endpoint"
                                                            pending={manage.pending === `delete-${endpoint.id}`}
                                                            disabled={busy}
                                                            onConfirm={() => void handleDelete(endpoint)}
                                                        />
                                                    </div>
                                                </div>
                                                {isOpen && <Deliveries endpoint={endpoint} />}
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </ResourceView>
                    </CardContent>
                </Card>
            </div>
        </WorkspacePage>
    );
}
