import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { apiFetch } from '@/lib/api';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';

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

interface ExportItem {
    id: string;
    status: string;
    expires_at: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Sessions & Privacy', href: '/security/account' },
];

export default function AccountSecurityPage() {
    const [sessions, setSessions] = useState<SessionItem[]>([]);
    const [signIns, setSignIns] = useState<SignInItem[]>([]);
    const [exportsList, setExportsList] = useState<ExportItem[]>([]);
    const [error, setError] = useState<string | null>(null);
    const [needsSudo, setNeedsSudo] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);

    const load = useCallback(async () => {
        const [sessRes, signRes, expRes] = await Promise.all([
            apiFetch('/api/v1/me/sessions'),
            apiFetch('/api/v1/me/sign-ins'),
            apiFetch('/api/v1/me/exports'),
        ]);
        if (sessRes.ok) {
            const json = (await sessRes.json()) as { data: SessionItem[] };
            setSessions(json.data);
        }
        if (signRes.ok) {
            const json = (await signRes.json()) as { data: SignInItem[] };
            setSignIns(json.data);
        }
        if (expRes.ok) {
            const json = (await expRes.json()) as { data: ExportItem[] };
            setExportsList(json.data);
        }
    }, []);

    useEffect(() => {
        void load();
    }, [load]);

    async function revokeSession(id: string) {
        setError(null);
        setNeedsSudo(false);
        const res = await apiFetch(`/api/v1/me/sessions/${id}`, { method: 'DELETE' });
        if (!res.ok) {
            const err = (await res.json().catch(() => null)) as { error?: { code?: string; message?: string } } | null;
            if (err?.error?.code === 'sudo_required') setNeedsSudo(true);
            setError(err?.error?.message ?? 'Failed to revoke session.');
            return;
        }
        await load();
    }

    async function requestExport() {
        setError(null);
        setNeedsSudo(false);
        const res = await apiFetch('/api/v1/me/exports', { method: 'POST' });
        if (!res.ok) {
            const err = (await res.json().catch(() => null)) as { error?: { code?: string; message?: string } } | null;
            if (err?.error?.code === 'sudo_required') setNeedsSudo(true);
            setError(err?.error?.message ?? 'Failed to request export.');
            return;
        }
        await load();
    }

    async function requestDeletion() {
        setError(null);
        setNeedsSudo(false);
        setDeleting(true);
        try {
            const res = await apiFetch('/api/v1/me/deletion', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ confirmation: 'DELETE' }),
            });
            if (!res.ok) {
                const err = (await res.json().catch(() => null)) as { error?: { code?: string; message?: string } } | null;
                if (err?.error?.code === 'sudo_required') setNeedsSudo(true);
                setDeleteDialogOpen(false);
                setError(err?.error?.message ?? 'Failed to request account deletion.');
                return;
            }
            setDeleteDialogOpen(false);
            router.visit('/login');
        } finally {
            setDeleting(false);
        }
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Sessions & Privacy" />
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

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Active Sessions</CardTitle>
                            <CardDescription>Revoke other browser sessions.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <ul className="divide-y rounded-md border">
                                {sessions.map((s) => (
                                    <li key={s.id} className="flex items-center justify-between p-3 text-sm">
                                        <div>
                                            <div className="font-medium">
                                                {s.browser} on {s.device} {s.current && <Badge>Current</Badge>}
                                            </div>
                                            <div className="text-muted-foreground text-xs">{s.ip ?? 'Unknown IP'}</div>
                                        </div>
                                        {!s.current && (
                                            <Button type="button" size="sm" variant="outline" onClick={() => void revokeSession(s.id)}>
                                                Revoke
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Recent Sign-Ins</CardTitle>
                            <CardDescription>Audit of authentication attempts.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <ul className="max-h-64 divide-y overflow-y-auto rounded-md border">
                                {signIns.map((ev) => (
                                    <li key={ev.id} className="flex items-center justify-between p-3 text-sm">
                                        <div>
                                            <div className="font-medium">{ev.method}</div>
                                            <div className="text-muted-foreground text-xs">
                                                {ev.ip ?? 'Unknown IP'} · {ev.occurred_at}
                                            </div>
                                        </div>
                                        <Badge variant="outline">{ev.status}</Badge>
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div>
                                <CardTitle>Personal Data Exports</CardTitle>
                                <CardDescription>Sudo-gated JSON export (1/day).</CardDescription>
                            </div>
                            <Button type="button" size="sm" onClick={() => void requestExport()}>
                                Request Export
                            </Button>
                        </CardHeader>
                        <CardContent>
                            {exportsList.length === 0 ? (
                                <p className="text-muted-foreground text-sm">No exports requested.</p>
                            ) : (
                                <ul className="divide-y rounded-md border">
                                    {exportsList.map((ex) => (
                                        <li key={ex.id} className="flex items-center justify-between p-3 text-sm">
                                            <div>
                                                <Badge>{ex.status}</Badge>
                                                <span className="text-muted-foreground ml-2 text-xs">Expires: {ex.expires_at ?? 'N/A'}</span>
                                            </div>
                                            {ex.status === 'ready' && (
                                                <a
                                                    href={`/api/v1/me/exports/${ex.id}/download`}
                                                    className="text-primary text-xs font-medium hover:underline"
                                                >
                                                    Download JSON
                                                </a>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Account Erasure</CardTitle>
                            <CardDescription>14-day grace period before permanent purge (requires sudo).</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Dialog open={deleteDialogOpen} onOpenChange={setDeleteDialogOpen}>
                                <DialogTrigger asChild>
                                    <Button type="button" variant="destructive">
                                        Request Account Deletion
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <DialogHeader>
                                        <DialogTitle>Request account deletion?</DialogTitle>
                                        <DialogDescription>
                                            This schedules permanent account erasure after a 14-day grace period and revokes your active sessions.
                                        </DialogDescription>
                                    </DialogHeader>
                                    <DialogFooter>
                                        <DialogClose asChild>
                                            <Button type="button" variant="outline" disabled={deleting}>
                                                Cancel
                                            </Button>
                                        </DialogClose>
                                        <Button type="button" variant="destructive" disabled={deleting} onClick={() => void requestDeletion()}>
                                            {deleting ? 'Requesting...' : 'Confirm Deletion'}
                                        </Button>
                                    </DialogFooter>
                                </DialogContent>
                            </Dialog>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
