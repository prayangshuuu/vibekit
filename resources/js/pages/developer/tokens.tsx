import { ConfirmDialog } from '@/components/confirm-dialog';
import { DateTime } from '@/components/date-time';
import { ErrorNotice } from '@/components/error-notice';
import { CheckboxGroup, FormField } from '@/components/form-field';
import { ResourceView } from '@/components/resource-view';
import { SecretNotice } from '@/components/secret-notice';
import { SubmitButton } from '@/components/submit-button';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useApiAction } from '@/hooks/use-api-action';
import { useApiResource } from '@/hooks/use-api-resource';
import { useModules } from '@/hooks/use-modules';
import WorkspacePage from '@/layouts/workspace-page';
import { apiRequest } from '@/lib/api';
import { toast } from '@/lib/toast';
import { type FormEvent, useState } from 'react';

interface TokenItem {
    id: string;
    name: string;
    abilities: string[];
    last_used_at: string | null;
    expires_at: string | null;
}

const TOKENS_PATH = '/api/v1/me/tokens';
const ABILITIES = ['profile:read', 'tickets:read', 'tickets:write', 'webhooks:read', 'ai:read', 'ai:run'] as const;

const DAY_MS = 86_400_000;
const MAX_LIFETIME_MS = 365 * DAY_MS - 5 * 60_000; // stay inside the API's 365-day limit despite clock skew

function expiryFromDays(days: number): string {
    const lifetime = Math.min(Math.max(days, 1) * DAY_MS, MAX_LIFETIME_MS);
    return new Date(Date.now() + lifetime).toISOString();
}

export default function TokensPage() {
    const isOn = useModules();
    const available = (ability: string) => (!ability.startsWith('tickets:') || isOn('tickets')) && (!ability.startsWith('ai:') || isOn('ai'));
    const [name, setName] = useState('');
    const [abilities, setAbilities] = useState<string[]>(['profile:read']);
    const [expiresInDays, setExpiresInDays] = useState('30');
    const [plaintext, setPlaintext] = useState<string | null>(null);
    const tokens = useApiResource<TokenItem[]>(TOKENS_PATH);
    const create = useApiAction();
    const revoke = useApiAction();

    async function handleCreate(event: FormEvent) {
        event.preventDefault();
        const result = await create.run('create', () =>
            apiRequest<{ token: string }>(TOKENS_PATH, {
                method: 'POST',
                body: { name, abilities, expires_at: expiryFromDays(Number(expiresInDays)) },
            }),
        );
        if (result.ok) {
            setPlaintext(result.data.data.token);
            setName('');
            await tokens.reload();
        }
    }

    async function handleRevoke(token: TokenItem) {
        const result = await revoke.run(token.id, () => apiRequest(`${TOKENS_PATH}/${token.id}`, { method: 'DELETE' }));
        if (result.ok) {
            toast(`Token "${token.name}" revoked.`, 'success');
            await tokens.reload();
        }
    }

    return (
        <WorkspacePage title="API Tokens" description="Give scripts and integrations limited access to your account." href="/developer/tokens">
            {plaintext && <SecretNotice title="Your new access token" value={plaintext} onDismiss={() => setPlaintext(null)} />}

            <div className="grid items-start gap-6 lg:grid-cols-3">
                <Card>
                    <CardHeader>
                        <CardTitle>New token</CardTitle>
                        <CardDescription>Grant only the abilities it needs.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={(event) => void handleCreate(event)} className="space-y-4">
                            <ErrorNotice error={create.error} />
                            <FormField id="token-name" label="Name" error={create.error?.field('name')}>
                                {(control) => <Input {...control} value={name} onChange={(e) => setName(e.target.value)} maxLength={120} required />}
                            </FormField>
                            <FormField
                                id="token-expiry"
                                label="Expires in (days)"
                                hint="Between 1 and 365."
                                error={create.error?.field('expires_at')}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="number"
                                        min={1}
                                        max={365}
                                        required
                                        value={expiresInDays}
                                        onChange={(e) => setExpiresInDays(e.target.value)}
                                    />
                                )}
                            </FormField>
                            <CheckboxGroup
                                legend="Abilities"
                                options={ABILITIES.filter(available)}
                                selected={abilities}
                                onChange={setAbilities}
                                error={abilities.length === 0 ? 'Select at least one ability.' : create.error?.field('abilities')}
                            />
                            <SubmitButton pending={create.pending !== null} disabled={abilities.length === 0} className="w-full">
                                Create token
                            </SubmitButton>
                        </form>
                    </CardContent>
                </Card>

                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle>Your tokens</CardTitle>
                        <CardDescription>Revoke any token you no longer use or that may be exposed.</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <ErrorNotice error={revoke.error} />
                        <ResourceView resource={tokens} empty="No API tokens yet.">
                            {(items) => (
                                <ul className="divide-y rounded-md border">
                                    {items.map((token) => (
                                        <li key={token.id} className="flex flex-wrap items-center justify-between gap-4 p-3">
                                            <div className="min-w-0">
                                                <p className="font-medium break-words">{token.name}</p>
                                                <div className="mt-1 flex flex-wrap gap-1">
                                                    {token.abilities.filter(available).map((ability) => (
                                                        <Badge key={ability} variant="secondary" className="font-mono">
                                                            {ability}
                                                        </Badge>
                                                    ))}
                                                </div>
                                                <p className="text-muted-foreground mt-1.5 text-xs">
                                                    Expires: <DateTime value={token.expires_at} /> · Last used:{' '}
                                                    <DateTime value={token.last_used_at} />
                                                </p>
                                            </div>
                                            <ConfirmDialog
                                                trigger="Revoke"
                                                triggerLabel={`Revoke ${token.name}`}
                                                title={`Revoke "${token.name}"?`}
                                                description="Anything using this token loses access immediately. This cannot be undone."
                                                confirmLabel="Revoke token"
                                                pending={revoke.pending === token.id}
                                                disabled={revoke.pending !== null}
                                                onConfirm={() => void handleRevoke(token)}
                                            />
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </ResourceView>
                    </CardContent>
                </Card>
            </div>
        </WorkspacePage>
    );
}
