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

interface TokenItem {
    id: string;
    name: string;
    abilities: string[];
    last_used_at: string | null;
    expires_at: string | null;
}

const ABILITIES = ['profile:read', 'tickets:read', 'tickets:write', 'webhooks:read', 'ai:read', 'ai:run'];

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'API Tokens', href: '/developer/tokens' },
];

const DAY_MS = 86_400_000;
const MAX_LIFETIME_MS = 365 * DAY_MS - 5 * 60_000; // stay inside the API's 365-day limit despite clock skew

function expiryFromDays(days: number): string {
    const lifetime = Math.min(Math.max(days, 1) * DAY_MS, MAX_LIFETIME_MS);
    return new Date(Date.now() + lifetime).toISOString();
}

export default function TokensPage() {
    const [tokens, setTokens] = useState<TokenItem[]>([]);
    const [name, setName] = useState('');
    const [selectedAbilities, setSelectedAbilities] = useState<string[]>(['profile:read']);
    const [expiresInDays, setExpiresInDays] = useState('30');
    const [plaintext, setPlaintext] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [needsSudo, setNeedsSudo] = useState(false);

    const load = useCallback(async () => {
        const res = await apiFetch('/api/v1/me/tokens');
        if (res.ok) {
            const json = (await res.json()) as { data: TokenItem[] };
            setTokens(json.data);
        }
    }, []);

    useEffect(() => {
        void load();
    }, [load]);

    function toggleAbility(ability: string) {
        setSelectedAbilities((prev) => (prev.includes(ability) ? prev.filter((a) => a !== ability) : [...prev, ability]));
    }

    async function handleCreate(e: FormEvent) {
        e.preventDefault();
        setError(null);
        setNeedsSudo(false);

        const res = await apiFetch('/api/v1/me/tokens', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                name,
                abilities: selectedAbilities,
                expires_at: expiryFromDays(Number(expiresInDays) || 30),
            }),
        });

        if (!res.ok) {
            const err = (await res.json().catch(() => null)) as { error?: { code?: string; message?: string } } | null;
            if (err?.error?.code === 'sudo_required') {
                setNeedsSudo(true);
            }
            setError(err?.error?.message ?? 'Failed to create token.');
            return;
        }

        const json = (await res.json()) as { data: { token: string } };
        setPlaintext(json.data.token);
        setName('');
        await load();
    }

    async function handleRevoke(id: string) {
        setError(null);
        setNeedsSudo(false);
        const res = await apiFetch(`/api/v1/me/tokens/${id}`, { method: 'DELETE' });
        if (!res.ok) {
            const err = (await res.json().catch(() => null)) as { error?: { code?: string; message?: string } } | null;
            if (err?.error?.code === 'sudo_required') {
                setNeedsSudo(true);
            }
            setError(err?.error?.message ?? 'Failed to revoke token.');
            return;
        }
        await load();
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="API Tokens" />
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

                {plaintext && (
                    <div className="rounded-md border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">
                        <div className="font-semibold">Copy your personal access token now (shown once):</div>
                        <code className="mt-2 block rounded bg-black/10 p-2 font-mono text-xs break-all">{plaintext}</code>
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle>Create Scoped Token</CardTitle>
                            <CardDescription>Requires active sudo session.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleCreate} className="space-y-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="token-name">Token Name</Label>
                                    <Input id="token-name" value={name} onChange={(e) => setName(e.target.value)} required />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="token-expiry">Expiry (days, max 365)</Label>
                                    <Input
                                        id="token-expiry"
                                        type="number"
                                        min={1}
                                        max={365}
                                        value={expiresInDays}
                                        onChange={(e) => setExpiresInDays(e.target.value)}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Abilities</Label>
                                    <div className="space-y-1.5">
                                        {ABILITIES.map((ability) => (
                                            <label key={ability} className="flex items-center gap-2 text-sm">
                                                <input
                                                    type="checkbox"
                                                    checked={selectedAbilities.includes(ability)}
                                                    onChange={() => toggleAbility(ability)}
                                                />
                                                <span>{ability}</span>
                                            </label>
                                        ))}
                                    </div>
                                </div>
                                <Button type="submit" className="w-full">
                                    Generate Token
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle>Active Tokens</CardTitle>
                            <CardDescription>Revoke compromised or unused tokens immediately.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {tokens.length === 0 ? (
                                <p className="text-muted-foreground text-sm">No API tokens created yet.</p>
                            ) : (
                                <ul className="divide-y rounded-md border">
                                    {tokens.map((t) => (
                                        <li key={t.id} className="flex items-center justify-between gap-4 p-3">
                                            <div>
                                                <div className="font-medium">{t.name}</div>
                                                <div className="mt-1 flex flex-wrap gap-1">
                                                    {t.abilities.map((a) => (
                                                        <Badge key={a} variant="secondary">
                                                            {a}
                                                        </Badge>
                                                    ))}
                                                </div>
                                                <div className="text-muted-foreground mt-1 text-xs">
                                                    Expires: {t.expires_at ?? 'Never'} · Last used: {t.last_used_at ?? 'Never'}
                                                </div>
                                            </div>
                                            <Button type="button" variant="destructive" size="sm" onClick={() => void handleRevoke(t.id)}>
                                                Revoke
                                            </Button>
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
