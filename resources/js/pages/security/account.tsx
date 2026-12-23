import { ConfirmDialog } from '@/components/confirm-dialog';
import { DateTime } from '@/components/date-time';
import { ErrorNotice } from '@/components/error-notice';
import { ResourceView } from '@/components/resource-view';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useApiAction } from '@/hooks/use-api-action';
import { useApiResource } from '@/hooks/use-api-resource';
import WorkspacePage from '@/layouts/workspace-page';
import { apiDownload, apiRequest } from '@/lib/api';
import { humanize } from '@/lib/format';
import { toast } from '@/lib/toast';
import { type ApiSchemas } from '@/types';
import { router } from '@inertiajs/react';

interface SessionItem {
    id: string;
    device: string;
    browser: string;
    ip: string | null;
    last_active_at: string;
    current: boolean;
}

interface SignInItem {
    id: string;
    method: string;
    status: string;
    ip: string | null;
    occurred_at: string;
}

type ExportItem = ApiSchemas['UserExportResource'];

const EXPORTS_PATH = '/api/v1/me/exports';

const hasPendingExport = (items: ExportItem[]) => items.some((item) => item.status === 'pending');

function SessionsCard() {
    const sessions = useApiResource<SessionItem[]>('/api/v1/me/sessions');
    const { run, pending, error } = useApiAction();

    async function revoke(session: SessionItem) {
        const result = await run(session.id, () => apiRequest(`/api/v1/me/sessions/${session.id}`, { method: 'DELETE' }));
        if (result.ok) {
            toast('Session signed out.', 'success');
            await sessions.reload();
        }
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle>Active sessions</CardTitle>
                <CardDescription>Sign out any browser you do not recognize.</CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
                <ErrorNotice error={error} />
                <ResourceView resource={sessions} empty="No active sessions found.">
                    {(items) => (
                        <ul tabIndex={0} aria-label="Active sessions" className="max-h-80 divide-y overflow-y-auto rounded-md border">
                            {items.map((session) => (
                                <li key={session.id} className="flex items-center justify-between gap-3 p-3 text-sm">
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2 font-medium">
                                            {session.browser} on {session.device} {session.current && <Badge>Current</Badge>}
                                        </div>
                                        <p className="text-muted-foreground mt-0.5 text-xs">
                                            <span>{session.ip ?? 'Unknown IP'}</span> · Active <DateTime value={session.last_active_at} />
                                        </p>
                                    </div>
                                    {!session.current && (
                                        <ConfirmDialog
                                            trigger="Revoke"
                                            title="Sign out this session?"
                                            description={`${session.browser} on ${session.device} will have to sign in again.`}
                                            confirmLabel="Sign out"
                                            pending={pending === session.id}
                                            disabled={pending !== null}
                                            onConfirm={() => void revoke(session)}
                                        />
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </ResourceView>
            </CardContent>
        </Card>
    );
}

function SignInsCard() {
    const signIns = useApiResource<SignInItem[]>('/api/v1/me/sign-ins');

    return (
        <Card>
            <CardHeader>
                <CardTitle>Recent sign-ins</CardTitle>
                <CardDescription>Successful and failed attempts on your account.</CardDescription>
            </CardHeader>
            <CardContent>
                <ResourceView resource={signIns} empty="No sign-ins recorded yet.">
                    {(items) => (
                        <ul tabIndex={0} aria-label="Recent sign-ins" className="max-h-80 divide-y overflow-y-auto rounded-md border">
                            {items.map((event) => (
                                <li key={event.id} className="flex items-center justify-between gap-3 p-3 text-sm">
                                    <div>
                                        <p className="font-medium">{humanize(event.method)}</p>
                                        <p className="text-muted-foreground mt-0.5 text-xs">
                                            {event.ip ?? 'Unknown IP'} · <DateTime value={event.occurred_at} />
                                        </p>
                                    </div>
                                    <StatusBadge status={event.status} />
                                </li>
                            ))}
                        </ul>
                    )}
                </ResourceView>
            </CardContent>
        </Card>
    );
}

function ExportsCard() {
    const exports = useApiResource<ExportItem[]>(EXPORTS_PATH, { pollWhile: hasPendingExport, pollInterval: 5000 });
    const { run, pending, error } = useApiAction();

    async function request() {
        const result = await run('request', () => apiRequest(EXPORTS_PATH, { method: 'POST' }));
        if (result.ok) {
            toast('Export requested. It will appear here when it is ready.', 'success');
            await exports.reload();
        }
    }

    return (
        <Card>
            <CardHeader className="flex flex-row items-start justify-between gap-4">
                <div className="space-y-1.5">
                    <CardTitle>Personal data exports</CardTitle>
                    <CardDescription>Download a JSON copy of your data, once every 24 hours.</CardDescription>
                </div>
                <Button type="button" size="sm" disabled={pending !== null} onClick={() => void request()}>
                    {pending === 'request' ? 'Requesting…' : 'Request export'}
                </Button>
            </CardHeader>
            <CardContent className="space-y-3">
                <ErrorNotice error={error} />
                <ResourceView resource={exports} empty="No exports requested.">
                    {(items) => (
                        <ul className="divide-y rounded-md border">
                            {items.map((item) => (
                                <li key={item.id} className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
                                    <div className="flex items-center gap-2">
                                        <StatusBadge status={item.status} />
                                        {item.expires_at && (
                                            <span className="text-muted-foreground text-xs">
                                                Expires: <DateTime value={item.expires_at} />
                                            </span>
                                        )}
                                    </div>
                                    {item.status === 'ready' && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={pending !== null}
                                            onClick={() =>
                                                void run(item.id, () =>
                                                    apiDownload(`${EXPORTS_PATH}/${item.id}/download`, `personal-data-export-${item.id}.json`),
                                                )
                                            }
                                        >
                                            {pending === item.id ? 'Downloading…' : 'Download'}
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </ResourceView>
            </CardContent>
        </Card>
    );
}

function DeletionCard() {
    const { run, pending, error } = useApiAction();

    async function requestDeletion() {
        const result = await run('delete', () => apiRequest('/api/v1/me/deletion', { method: 'POST', body: { confirmation: 'DELETE' } }));
        if (result.ok) {
            router.visit('/login');
        }
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle>Delete account</CardTitle>
                <CardDescription>Your data is permanently erased after a 14-day grace period.</CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
                <ErrorNotice error={error} />
                <ConfirmDialog
                    trigger="Request Account Deletion"
                    triggerVariant="destructive"
                    size="default"
                    title="Request account deletion?"
                    description="You will be signed out everywhere now, and your account will be permanently erased after 14 days."
                    confirmLabel="Confirm Deletion"
                    pending={pending !== null}
                    onConfirm={() => void requestDeletion()}
                />
            </CardContent>
        </Card>
    );
}

export default function AccountSecurityPage() {
    return (
        <WorkspacePage title="Sessions & Privacy" description="See where you are signed in and control your data." href="/security/account">
            <div className="grid items-start gap-6 lg:grid-cols-2">
                <SessionsCard />
                <SignInsCard />
                <ExportsCard />
                <DeletionCard />
            </div>
        </WorkspacePage>
    );
}
