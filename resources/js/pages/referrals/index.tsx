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

interface ReferralSummary {
    code: string;
    url: string;
    clicks: number;
    signups: number;
    qualified: number;
    rewarded: number;
}

interface InviteItem {
    id: string;
    email_masked: string;
    status: string;
    expires_at: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Referrals', href: '/referrals' },
];

export default function ReferralsPage() {
    const [summary, setSummary] = useState<ReferralSummary | null>(null);
    const [invites, setInvites] = useState<InviteItem[]>([]);
    const [email, setEmail] = useState('');
    const [error, setError] = useState<string | null>(null);

    const load = useCallback(async () => {
        const [meRes, invRes] = await Promise.all([apiFetch('/api/v1/referrals/me'), apiFetch('/api/v1/referrals/invites')]);
        if (meRes.ok) {
            const json = (await meRes.json()) as { data: ReferralSummary };
            setSummary(json.data);
        } else {
            const err = (await meRes.json().catch(() => null)) as { error?: { message?: string } } | null;
            setError(err?.error?.message ?? 'Referrals are currently unavailable.');
        }
        if (invRes.ok) {
            const json = (await invRes.json()) as { data: InviteItem[] };
            setInvites(json.data);
        }
    }, []);

    useEffect(() => {
        void load();
    }, [load]);

    async function handleInvite(e: FormEvent) {
        e.preventDefault();
        setError(null);
        const res = await apiFetch('/api/v1/referrals/invites', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email }),
        });

        if (!res.ok) {
            const err = (await res.json().catch(() => null)) as { error?: { message?: string } } | null;
            setError(err?.error?.message ?? 'Failed to send invite.');
            return;
        }

        setEmail('');
        await load();
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Referrals" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                {error && (
                    <div className="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        {error}
                    </div>
                )}

                {summary && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Your Referral Code: {summary.code}</CardTitle>
                            <CardDescription>
                                Share link: <code className="font-mono">{summary.url}</code> · Clicks: {summary.clicks} · Sign-ups: {summary.signups}
                            </CardDescription>
                        </CardHeader>
                    </Card>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle>Send Email Invite</CardTitle>
                            <CardDescription>Invite a teammate or friend.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleInvite} className="space-y-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="invite-email">Email</Label>
                                    <Input id="invite-email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required />
                                </div>
                                <Button type="submit" className="w-full">
                                    Send Invite
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle>Sent Invites</CardTitle>
                            <CardDescription>Email addresses are masked for privacy.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {invites.length === 0 ? (
                                <p className="text-muted-foreground text-sm">No invites sent yet.</p>
                            ) : (
                                <ul className="divide-y rounded-md border">
                                    {invites.map((inv) => (
                                        <li key={inv.id} className="flex items-center justify-between p-3 text-sm">
                                            <div>
                                                <div className="font-medium">{inv.email_masked}</div>
                                                <div className="text-muted-foreground text-xs">Expires: {inv.expires_at}</div>
                                            </div>
                                            <Badge>{inv.status}</Badge>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
