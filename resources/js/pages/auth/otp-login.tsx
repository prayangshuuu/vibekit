import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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

            {status && <div className="mb-4 text-center text-sm font-medium text-green-700 dark:text-green-400">{status}</div>}

            <form onSubmit={submitIssue} className="space-y-4">
                <div className="grid gap-2">
                    <Label htmlFor="otp-email">Email address</Label>
                    <Input
                        id="otp-email"
                        type="email"
                        required
                        autoComplete="email"
                        value={issueForm.data.email}
                        onChange={(e) => issueForm.setData('email', e.target.value)}
                        placeholder="email@example.com"
                    />
                    <InputError message={issueForm.errors.email} />
                </div>
                {turnstile.widget(issueForm.errors)}
                <Button type="submit" className="w-full" disabled={issueForm.processing || !turnstile.ready}>
                    Send sign-in code
                </Button>
            </form>

            {challengeId && (
                <form onSubmit={submitVerify} className="border-border mt-6 space-y-4 border-t pt-6">
                    <div className="grid gap-2">
                        <Label htmlFor="otp-code">6-digit code</Label>
                        <Input
                            id="otp-code"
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
                        <InputError message={verifyForm.errors.code ?? (verifyForm.errors as Record<string, string>).challenge_id} />
                    </div>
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
