import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

export default function TwoFactorChallenge() {
    const [useRecovery, setUseRecovery] = useState(false);
    const { data, setData, post, processing, errors } = useForm({
        code: '',
        recovery_code: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/two-factor-challenge');
    };

    return (
        <AuthLayout
            title="Two-factor authentication"
            description={
                useRecovery ? 'Enter one of your single-use emergency recovery codes.' : 'Enter the 6-digit code from your authenticator app.'
            }
        >
            <Head title="Two-factor authentication" />

            <form onSubmit={submit} className="space-y-4">
                {!useRecovery ? (
                    <div className="grid gap-2">
                        <Label htmlFor="totp-code">Authenticator code</Label>
                        <Input
                            id="totp-code"
                            type="text"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            maxLength={6}
                            required
                            autoFocus
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value)}
                            placeholder="123456"
                        />
                        <InputError message={errors.recovery_code || errors.code} />
                    </div>
                ) : (
                    <div className="grid gap-2">
                        <Label htmlFor="recovery-code">Recovery code</Label>
                        <Input
                            id="recovery-code"
                            type="text"
                            required
                            autoFocus
                            value={data.recovery_code}
                            onChange={(e) => setData('recovery_code', e.target.value)}
                            placeholder="XXXX-XXXX"
                        />
                        <InputError message={errors.recovery_code || errors.code} />
                    </div>
                )}

                <Button type="submit" className="w-full" disabled={processing}>
                    Verify
                </Button>
            </form>

            <div className="mt-4 text-center">
                <button
                    type="button"
                    onClick={() => {
                        setUseRecovery(!useRecovery);
                        setData({ code: '', recovery_code: '' });
                    }}
                    className="text-muted-foreground hover:text-foreground text-sm underline underline-offset-4"
                >
                    {useRecovery ? 'Use an authenticator code instead' : 'Use a recovery code'}
                </button>
            </div>
        </AuthLayout>
    );
}
