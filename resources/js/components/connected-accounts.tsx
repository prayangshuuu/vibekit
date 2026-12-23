import { ConfirmDialog } from '@/components/confirm-dialog';
import { ErrorNotice } from '@/components/error-notice';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { PROVIDER_LABELS, ProviderIcon } from '@/components/oauth-buttons';
import { SubmitButton } from '@/components/submit-button';
import { useApiAction } from '@/hooks/use-api-action';
import { apiSubmit } from '@/lib/api';
import { ensureSudo } from '@/lib/sudo';
import { router, usePage } from '@inertiajs/react';

export interface Connection {
    key: string;
    enabled: boolean;
    linked: boolean;
}

export function ConnectedAccounts({ connections }: { connections: Connection[] }) {
    const { errors } = usePage().props;
    const { run, pending, error } = useApiAction();

    // Confirm first: the link route leaves the app, so it cannot ask for confirmation in place.
    const connect = (provider: string) =>
        run(provider, async () => {
            if (await ensureSudo()) {
                window.location.assign(`/oauth/${provider}/link`);
            }
        });

    async function disconnect(provider: string) {
        if ((await run(provider, () => apiSubmit(`/oauth/${provider}`, 'DELETE'))).ok) {
            router.reload();
        }
    }

    return (
        <section className="space-y-4">
            <HeadingSmall title="Connected accounts" description="Sign in with an account you already have" />
            <InputError message={errors?.oauth} />
            <ErrorNotice error={error} />
            <ul className="divide-y rounded-md border">
                {connections.map(({ key, linked }) => {
                    const label = PROVIDER_LABELS[key] ?? key;

                    return (
                        <li key={key} className="flex items-center justify-between gap-3 p-3">
                            <span className="flex items-center gap-3 text-sm font-medium">
                                <ProviderIcon provider={key} />
                                {label}
                            </span>
                            {linked ? (
                                <ConfirmDialog
                                    trigger="Disconnect"
                                    triggerLabel={`Disconnect ${label}`}
                                    title={`Disconnect ${label}?`}
                                    description={`You will no longer be able to sign in with ${label}.`}
                                    confirmLabel="Disconnect"
                                    pending={pending === key}
                                    onConfirm={() => void disconnect(key)}
                                />
                            ) : (
                                <SubmitButton
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    aria-label={`Connect ${label}`}
                                    pending={pending === key}
                                    onClick={() => void connect(key)}
                                >
                                    Connect
                                </SubmitButton>
                            )}
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
