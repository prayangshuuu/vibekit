import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
                    <FormField id="totp-code" label="Authenticator code" error={errors.recovery_code || errors.code}>
                        {(control) => (
                            <Input
                                {...control}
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
                        )}
                    </FormField>
                ) : (
                    <FormField id="recovery-code" label="Recovery code" error={errors.recovery_code || errors.code}>
                        {(control) => (
                            <Input
                                {...control}
                                type="text"
                                required
                                autoFocus
                                value={data.recovery_code}
                                onChange={(e) => setData('recovery_code', e.target.value)}
                                placeholder="XXXX-XXXX"
                            />
                        )}
                    </FormField>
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
