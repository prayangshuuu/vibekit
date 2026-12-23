import { ErrorNotice } from '@/components/error-notice';
import { FormField } from '@/components/form-field';
import { SubmitButton } from '@/components/submit-button';
import { Input } from '@/components/ui/input';
import { useApiAction } from '@/hooks/use-api-action';
import AuthLayout from '@/layouts/auth-layout';
import { provePasskey } from '@/lib/passkeys';
import { type SudoMethods } from '@/lib/sudo';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

export default function Sudo({ methods }: { methods: SudoMethods }) {
    const { data, setData, post, processing } = useForm({ password: '', code: '' });
    const { errors } = usePage().props;
    const { run, pending, error } = useApiAction();
    const canConfirm = methods.password || methods.passkey;

    async function confirmWithPasskey() {
        const result = await run('passkey', () => provePasskey('/sudo/passkey/options'));
        if (result.ok) {
            router.post('/sudo/passkey/verify', { ...result.data, code: data.code });
        }
    }

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (methods.password) {
            post('/sudo');
        } else if (methods.passkey) {
            void confirmWithPasskey();
        } else {
            router.post('/sudo/password-link');
        }
    };

    return (
        <AuthLayout
            title={canConfirm ? 'Confirm your identity' : 'Set a password first'}
            description={
                canConfirm
                    ? 'You will not be asked again for 10 minutes.'
                    : 'Sensitive actions need a password or passkey. We can email you a link to set a password. You will be signed out until you use it.'
            }
        >
            <Head title="Confirm identity" />

            <form onSubmit={submit} className="space-y-4">
                <ErrorNotice error={error} />
                {(errors.credential || errors.challenge_id || errors.email) && (
                    <p role="alert" className="text-destructive text-sm">
                        {errors.credential || errors.challenge_id || errors.email}
                    </p>
                )}
                {methods.password && (
                    <FormField id="sudo-password" label="Password" error={errors.password}>
                        {(control) => (
                            <Input
                                {...control}
                                type="password"
                                autoComplete="current-password"
                                required
                                autoFocus
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                            />
                        )}
                    </FormField>
                )}
                {canConfirm && methods.totp && (
                    <FormField id="sudo-code" label="Authenticator code" error={errors.code}>
                        {(control) => (
                            <Input
                                {...control}
                                inputMode="numeric"
                                autoComplete="one-time-code"
                                maxLength={6}
                                required
                                value={data.code}
                                onChange={(e) => setData('code', e.target.value)}
                                placeholder="123456"
                            />
                        )}
                    </FormField>
                )}
                <SubmitButton className="w-full" pending={processing || pending !== null}>
                    {methods.password ? 'Confirm' : methods.passkey ? 'Confirm with passkey' : 'Email me a link'}
                </SubmitButton>
                {methods.password && methods.passkey && (
                    <SubmitButton
                        type="button"
                        variant="outline"
                        className="w-full"
                        pending={pending !== null}
                        disabled={processing || (methods.totp && data.code.length !== 6)}
                        onClick={() => void confirmWithPasskey()}
                    >
                        Use a passkey instead
                    </SubmitButton>
                )}
            </form>
        </AuthLayout>
    );
}
