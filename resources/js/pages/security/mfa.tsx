import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Multi-factor authentication',
        href: '/security/mfa',
    },
];

interface MfaProps {
    totpEnabled: boolean;
    enrollment?: {
        secret: string;
        otpauth_url: string;
        qr_svg: string;
    } | null;
    recoveryCodes?: string[] | null;
}

export default function Mfa({ totpEnabled, enrollment, recoveryCodes }: MfaProps) {
    const confirmForm = useForm({ code: '' });

    const submitConfirm: FormEventHandler = (e) => {
        e.preventDefault();
        confirmForm.post('/security/mfa/totp/confirm');
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Multi-factor authentication" />
            <SettingsLayout>
                <div className="border-border bg-card max-w-xl space-y-6 rounded-lg border p-6">
                    <div>
                        <h1 className="text-xl font-semibold">Two-factor authentication (TOTP)</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {totpEnabled ? 'Authenticator app is enabled.' : 'Protect your account with an authenticator app.'}
                        </p>
                    </div>

                    {!totpEnabled && !enrollment && (
                        <Button type="button" onClick={() => router.post('/security/mfa/totp/begin')}>
                            Begin TOTP enrollment
                        </Button>
                    )}

                    {enrollment && (
                        <div className="border-border space-y-4 border-t pt-4">
                            <p className="text-sm">
                                Scan this QR code or enter secret: <code className="font-mono">{enrollment.secret}</code>
                            </p>
                            <div className="inline-block rounded bg-white p-3" dangerouslySetInnerHTML={{ __html: enrollment.qr_svg }} />
                            <form onSubmit={submitConfirm} className="space-y-3">
                                <div className="grid gap-2">
                                    <Label htmlFor="confirm-totp">Confirmation code</Label>
                                    <Input
                                        id="confirm-totp"
                                        type="text"
                                        maxLength={6}
                                        required
                                        value={confirmForm.data.code}
                                        onChange={(e) => confirmForm.setData('code', e.target.value)}
                                    />
                                    <InputError message={confirmForm.errors.code} />
                                </div>
                                <Button type="submit" disabled={confirmForm.processing}>
                                    Confirm and enable
                                </Button>
                            </form>
                        </div>
                    )}

                    {recoveryCodes && (
                        <div className="border-border bg-muted/40 space-y-2 rounded border p-4">
                            <p className="text-sm font-medium">Save these recovery codes (shown once):</p>
                            <ul className="grid grid-cols-2 gap-2 font-mono text-xs">
                                {recoveryCodes.map((code) => (
                                    <li key={code}>{code}</li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {totpEnabled && (
                        <div className="border-border flex flex-wrap gap-3 border-t pt-4">
                            <Button type="button" variant="outline" onClick={() => router.post('/security/mfa/totp/recovery-codes')}>
                                Rotate recovery codes
                            </Button>
                            <Button type="button" variant="destructive" onClick={() => router.delete('/security/mfa/totp')}>
                                Disable TOTP
                            </Button>
                        </div>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
