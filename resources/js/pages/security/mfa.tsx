import { ConfirmDialog } from '@/components/confirm-dialog';
import { ConnectedAccounts, type Connection } from '@/components/connected-accounts';
import { CopyButton } from '@/components/copy-button';
import { FormField } from '@/components/form-field';
import HeadingSmall from '@/components/heading-small';
import { PasskeyManager } from '@/components/passkey-manager';
import { StatusBadge } from '@/components/status-badge';
import { SubmitButton } from '@/components/submit-button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { type FormEventHandler, useEffect, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Security & MFA', href: '/security/mfa' }];

interface Enrollment {
    secret: string;
    otpauth_url: string;
    qr_svg: string;
}

interface MfaProps {
    totpEnabled: boolean;
    enrollment?: Enrollment | null;
    recoveryCodes?: string[] | null;
    connections?: Connection[];
}

export default function Mfa({ totpEnabled, enrollment, recoveryCodes, connections = [] }: MfaProps) {
    const confirmForm = useForm({ code: '' });
    const [busy, setBusy] = useState(false);

    // The server sends the QR code only once. Keep it, so a mistyped code does not end the setup.
    const [activeEnrollment, setActiveEnrollment] = useState<Enrollment | null>(enrollment ?? null);
    useEffect(() => {
        if (enrollment) {
            setActiveEnrollment(enrollment);
        }
    }, [enrollment]);

    const visit = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };

    const submitConfirm: FormEventHandler = (e) => {
        e.preventDefault();
        confirmForm.post('/security/mfa/totp/confirm', {
            preserveScroll: true,
            onSuccess: () => setActiveEnrollment(null),
            onFinish: () => confirmForm.reset('code'),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Security & MFA" />
            <SettingsLayout>
                <div className="space-y-6">
                    <div className="flex items-start justify-between gap-4">
                        <HeadingSmall title="Two-factor authentication" description="Require a code from your authenticator app when you sign in" />
                        <StatusBadge status={totpEnabled ? 'enabled' : 'off'} />
                    </div>

                    {recoveryCodes && (
                        <div className="space-y-3 rounded-md border border-emerald-300 bg-emerald-50 p-4 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">
                            <p className="text-sm font-semibold">Save your recovery codes</p>
                            <p className="text-xs">
                                Each code signs you in once if you lose your authenticator. You will not be able to see them again.
                            </p>
                            <ul className="grid grid-cols-2 gap-2 font-mono text-xs">
                                {recoveryCodes.map((code) => (
                                    <li key={code}>{code}</li>
                                ))}
                            </ul>
                            <CopyButton value={recoveryCodes.join('\n')} label="Copy codes" />
                        </div>
                    )}

                    {!totpEnabled && !activeEnrollment && (
                        <SubmitButton type="button" pending={busy} onClick={() => router.post('/security/mfa/totp/begin', {}, visit)}>
                            Set up authenticator
                        </SubmitButton>
                    )}

                    {!totpEnabled && activeEnrollment && (
                        <div className="space-y-4">
                            <p className="text-sm">Scan this QR code with your authenticator app, or enter the secret manually.</p>
                            <div
                                role="img"
                                aria-label="Authenticator setup QR code"
                                className="inline-block rounded bg-white p-3"
                                dangerouslySetInnerHTML={{ __html: activeEnrollment.qr_svg }}
                            />
                            <div className="flex flex-wrap items-center gap-3">
                                <code className="bg-muted rounded px-2 py-1 font-mono text-sm break-all">{activeEnrollment.secret}</code>
                                <CopyButton value={activeEnrollment.secret} label="Copy secret" />
                            </div>
                            <form onSubmit={submitConfirm} className="space-y-3">
                                <FormField id="confirm-totp" label="6-digit code" error={confirmForm.errors.code}>
                                    {(control) => (
                                        <Input
                                            {...control}
                                            inputMode="numeric"
                                            autoComplete="one-time-code"
                                            maxLength={6}
                                            required
                                            value={confirmForm.data.code}
                                            onChange={(e) => confirmForm.setData('code', e.target.value)}
                                        />
                                    )}
                                </FormField>
                                <SubmitButton pending={confirmForm.processing}>Confirm and enable</SubmitButton>
                            </form>
                        </div>
                    )}

                    {totpEnabled && (
                        <div className="flex flex-wrap gap-3">
                            <ConfirmDialog
                                trigger="New recovery codes"
                                title="Generate new recovery codes?"
                                description="Your existing recovery codes stop working immediately."
                                confirmLabel="Generate codes"
                                destructive={false}
                                pending={busy}
                                onConfirm={() => router.post('/security/mfa/totp/recovery-codes', {}, visit)}
                            />
                            <ConfirmDialog
                                trigger="Turn off"
                                triggerLabel="Turn off two-factor authentication"
                                triggerVariant="destructive"
                                title="Turn off two-factor authentication?"
                                description="You will no longer be asked for a code when you sign in."
                                confirmLabel="Turn off"
                                pending={busy}
                                onConfirm={() => router.delete('/security/mfa/totp', visit)}
                            />
                        </div>
                    )}
                </div>
                <PasskeyManager />
                {connections.length > 0 && <ConnectedAccounts connections={connections} />}
            </SettingsLayout>
        </AppLayout>
    );
}
