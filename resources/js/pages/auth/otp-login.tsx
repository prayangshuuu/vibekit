import { FormField } from '@/components/form-field';
import { FormStatus } from '@/components/form-status';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTurnstile } from '@/hooks/use-turnstile';
import AuthLayout from '@/layouts/auth-layout';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface OtpLoginProps {
    challengeId?: string | null;
    status?: string | null;
    turnstileSiteKey?: string | null;
}

export default function OtpLogin({ challengeId, status, turnstileSiteKey = null }: OtpLoginProps) {
    const turnstile = useTurnstile(turnstileSiteKey, 'otp');
    const issueForm = useForm({
        email: '',
    });

    const verifyForm = useForm({ code: '' });

    const submitIssue: FormEventHandler = (e) => {
        e.preventDefault();
        issueForm.transform(turnstile.addToken);
        issueForm.post('/login/otp', { onFinish: turnstile.reset });
    };

    const submitVerify: FormEventHandler = (e) => {
        e.preventDefault();
        // Read the challenge from props: this page stays mounted after a code is sent, so form state would be stale.
        verifyForm.transform((data) => ({ ...data, challenge_id: challengeId ?? '' }));
        verifyForm.post('/login/otp/verify', { onError: () => verifyForm.reset('code') });
    };

    return (
        <AuthLayout title="Sign in with email code" description="Enter your verified email to receive a 6-digit code.">
            <Head title="Email code sign in" />

            <FormStatus message={status} />

            <form onSubmit={submitIssue} className="space-y-4">
                <FormField id="otp-email" label="Email address" error={issueForm.errors.email}>
                    {(control) => (
                        <Input
                            {...control}
                            type="email"
                            required
                            autoComplete="email"
                            value={issueForm.data.email}
                            onChange={(e) => issueForm.setData('email', e.target.value)}
                            placeholder="email@example.com"
                        />
                    )}
                </FormField>
                {turnstile.widget(issueForm.errors)}
                <Button type="submit" className="w-full" disabled={issueForm.processing || !turnstile.ready}>
                    Send sign-in code
                </Button>
            </form>

            {challengeId && (
                <form onSubmit={submitVerify} className="border-border mt-6 space-y-4 border-t pt-6">
                    <FormField
                        id="otp-code"
                        label="6-digit code"
                        error={verifyForm.errors.code ?? (verifyForm.errors as Record<string, string>).challenge_id}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                type="text"
                                inputMode="numeric"
                                autoComplete="one-time-code"
                                autoFocus
                                maxLength={6}
                                required
                                value={verifyForm.data.code}
                                onChange={(e) => verifyForm.setData('code', e.target.value)}
                                placeholder="123456"
                            />
                        )}
                    </FormField>
                    <Button type="submit" className="w-full" disabled={verifyForm.processing}>
                        Verify and sign in
                    </Button>
                </form>
            )}

            <div className="text-muted-foreground mt-4 text-center text-sm">
                <TextLink href="/login">Back to password sign in</TextLink>
            </div>
        </AuthLayout>
    );
}
