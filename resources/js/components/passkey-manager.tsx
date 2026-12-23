import { ConfirmDialog } from '@/components/confirm-dialog';
import { DateTime } from '@/components/date-time';
import { ErrorNotice } from '@/components/error-notice';
import { FormField } from '@/components/form-field';
import HeadingSmall from '@/components/heading-small';
import { ResourceView } from '@/components/resource-view';
import { SubmitButton } from '@/components/submit-button';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useApiAction } from '@/hooks/use-api-action';
import { useApiResource } from '@/hooks/use-api-resource';
import { apiRequest } from '@/lib/api';
import { createPasskey, passkeyProblem } from '@/lib/passkeys';
import { toast } from '@/lib/toast';
import { type FormEvent, useState } from 'react';

interface PasskeySummary {
    id: string;
    name: string;
    created_at: string | null;
    last_used_at: string | null;
}

export function PasskeyManager() {
    const passkeys = useApiResource<PasskeySummary[]>('/api/v1/me/passkeys');
    const { run, pending, error } = useApiAction();
    const [name, setName] = useState('');
    const [editing, setEditing] = useState<{ id: string; name: string } | null>(null);
    const problem = passkeyProblem();

    async function add(event: FormEvent) {
        event.preventDefault();
        if ((await run('add', () => createPasskey(name))).ok) {
            setName('');
            toast('Passkey added.', 'success');
            await passkeys.reload();
        }
    }

    async function rename(event: FormEvent) {
        event.preventDefault();
        if (editing === null) {
            return;
        }
        const result = await run('rename', () => apiRequest(`/api/v1/me/passkeys/${editing.id}`, { method: 'PATCH', body: { name: editing.name } }));
        if (result.ok) {
            setEditing(null);
            await passkeys.reload();
        }
    }

    async function remove(id: string) {
        if ((await run(`remove-${id}`, () => apiRequest(`/api/v1/me/passkeys/${id}`, { method: 'DELETE' }))).ok) {
            toast('Passkey removed.', 'success');
            await passkeys.reload();
        }
    }

    return (
        <section className="space-y-4">
            <HeadingSmall title="Passkeys" description="Sign in with your fingerprint, face or device PIN instead of a password" />
            {!error?.field('name') && <ErrorNotice error={error} />}

            <ResourceView resource={passkeys} empty="No passkeys yet.">
                {(items) => (
                    <ul className="divide-y rounded-md border">
                        {items.map((passkey) => (
                            <li key={passkey.id} className="flex flex-wrap items-center justify-between gap-3 p-3">
                                {editing?.id === passkey.id ? (
                                    <form onSubmit={(event) => void rename(event)} className="flex flex-1 flex-wrap gap-2">
                                        <Input
                                            aria-label="Passkey name"
                                            className="min-w-40 flex-1"
                                            required
                                            autoFocus
                                            maxLength={120}
                                            value={editing.name}
                                            onChange={(e) => setEditing({ id: passkey.id, name: e.target.value })}
                                        />
                                        <SubmitButton pending={pending === 'rename'}>Save</SubmitButton>
                                        <Button type="button" variant="outline" onClick={() => setEditing(null)}>
                                            Cancel
                                        </Button>
                                    </form>
                                ) : (
                                    <>
                                        <div className="min-w-0">
                                            <p className="text-sm font-medium break-words">{passkey.name}</p>
                                            <p className="text-muted-foreground text-xs">
                                                Added <DateTime value={passkey.created_at} fallback="unknown" /> · Last used:{' '}
                                                <DateTime value={passkey.last_used_at} />
                                            </p>
                                        </div>
                                        <div className="flex gap-2">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                aria-label={`Rename ${passkey.name}`}
                                                disabled={pending !== null}
                                                onClick={() => setEditing({ id: passkey.id, name: passkey.name })}
                                            >
                                                Rename
                                            </Button>
                                            <ConfirmDialog
                                                trigger="Remove"
                                                triggerLabel={`Remove ${passkey.name}`}
                                                title={`Remove "${passkey.name}"?`}
                                                description="You will no longer be able to sign in with it."
                                                confirmLabel="Remove passkey"
                                                pending={pending === `remove-${passkey.id}`}
                                                onConfirm={() => void remove(passkey.id)}
                                            />
                                        </div>
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </ResourceView>

            {problem ? (
                <p className="text-muted-foreground text-sm">{problem}</p>
            ) : (
                <form onSubmit={(event) => void add(event)} className="space-y-3">
                    <FormField id="passkey-name" label="Name for this passkey" error={error?.field('name')}>
                        {(control) => (
                            <Input
                                {...control}
                                required
                                maxLength={120}
                                placeholder="Work laptop"
                                value={name}
                                onChange={(e) => setName(e.target.value)}
                            />
                        )}
                    </FormField>
                    <SubmitButton pending={pending === 'add'}>Add a passkey</SubmitButton>
                </form>
            )}
        </section>
    );
}
