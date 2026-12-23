import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Fingerprint, LoaderCircle, ShieldCheck, User } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import { ErrorNotice } from '@/components/error-notice';
import { FormField } from '@/components/form-field';
import { FormStatus } from '@/components/form-status';
import { OAuthButtons } from '@/components/oauth-buttons';
import { SubmitButton } from '@/components/submit-button';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useApiAction } from '@/hooks/use-api-action';
import { useModules } from '@/hooks/use-modules';
import { useTurnstile } from '@/hooks/use-turnstile';
import AuthLayout from '@/layouts/auth-layout';
import { passkeyProblem, provePasskey } from '@/lib/passkeys';

type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
};

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
    demoLoginEnabled?: boolean;
    demoIsPublic?: boolean;
    oauthProviders?: string[];
    turnstileSiteKey?: string | null;
}

export default function Login({
    status,
    canResetPassword,
    demoLoginEnabled = false,
    demoIsPublic = false,
    oauthProviders = [],
    turnstileSiteKey = null,
}: LoginProps) {
    const isOn = useModules();
    const turnstile = useTurnstile(turnstileSiteKey, 'login');
    const [demoRole, setDemoRole] = useState<'user' | 'admin' | null>(null);
    const { data, setData, post, transform, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    const { errors: pageErrors } = usePage().props;
    const passkey = useApiAction();
    const externalError = pageErrors.oauth || pageErrors.credential || pageErrors.challenge_id;

    async function signInWithPasskey() {
        const result = await passkey.run('passkey', () => provePasskey('/login/passkey/options'));
        if (result.ok) {
            router.post('/login/passkey/verify', { ...result.data });
        }
    }

    const handleDemoLogin = (role: 'user' | 'admin') => {
        setDemoRole(role);
        router.post(
            route('login.demo'),
            { role },
            {
                onFinish: () => setDemoRole(null),
            },
        );
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        transform(turnstile.addToken);
        post(route('login'), {
            onFinish: () => {
                reset('password');
                turnstile.reset();
            },
        });
    };

    return (
        <AuthLayout title="Log in to your account" description="Enter your email and password below to log in">
            <Head title="Log in" />

            <FormStatus message={status} />

            {externalError && (
                <p role="alert" className="text-danger text-center text-sm">
                    {externalError}
                </p>
            )}
            <ErrorNotice error={passkey.error} />

            <form className="flex flex-col gap-6" onSubmit={submit}>
                <div className="grid gap-4">
                    <FormField id="email" label="Email address" error={errors.email}>
                        {(control) => (
                            <Input
                                {...control}
                                type="email"
                                required
                                autoFocus
                                autoComplete="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                placeholder="email@example.com"
                            />
                        )}
                    </FormField>

                    <FormField
                        id="password"
                        label="Password"
                        error={errors.password}
                        aside={
                            canResetPassword && (
                                <TextLink href={route('password.request')} className="text-sm">
                                    Forgot password?
                                </TextLink>
                            )
                        }
                    >
                        {(control) => (
                            <Input
                                {...control}
                                type="password"
                                required
                                autoComplete="current-password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                placeholder="Password"
                            />
                        )}
                    </FormField>

                    <div className="flex items-center space-x-3">
                        <Checkbox
                            id="remember"
                            name="remember"
                            checked={data.remember}
                            onCheckedChange={(checked) => setData('remember', Boolean(checked))}
                        />
                        <Label htmlFor="remember">Remember me</Label>
                    </div>

                    {turnstile.widget(errors)}

                    <Button type="submit" className="mt-4 w-full" disabled={processing || demoRole !== null || !turnstile.ready}>
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Log in
                    </Button>
                    <Button variant="outline" className="w-full" asChild>
                        <Link href="/login/otp">Email me a sign-in code</Link>
                    </Button>
                    {passkeyProblem() === null && (
                        <SubmitButton
                            type="button"
                            variant="outline"
                            className="w-full"
                            pending={passkey.pending !== null}
                            onClick={() => void signInWithPasskey()}
                        >
                            <Fingerprint aria-hidden />
                            Sign in with a passkey
                        </SubmitButton>
                    )}
                    <OAuthButtons providers={oauthProviders} />
                </div>

                {demoLoginEnabled && (
                    <div className="border-border space-y-3 border-t pt-4">
                        <p className="text-muted-foreground text-center text-xs font-medium tracking-wide uppercase">One-Click Demo Login</p>
                        <div className="grid grid-cols-2 gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={processing || demoRole !== null}
                                onClick={() => handleDemoLogin('user')}
                            >
                                {demoRole === 'user' ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <User className="h-4 w-4" />}
                                Demo User
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={processing || demoRole !== null}
                                onClick={() => handleDemoLogin('admin')}
                            >
                                {demoRole === 'admin' ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <ShieldCheck className="h-4 w-4" />}
                                Demo Admin
                            </Button>
                        </div>
                        {demoIsPublic && (
                            <p className="text-muted-foreground text-center text-xs">
                                Demo Admin has full access. Anyone can use these accounts, so don't enter personal details. Changes are reset every 24
                                hours.
                            </p>
                        )}
                    </div>
                )}

                {isOn('registrations') && (
                    <div className="text-muted-foreground text-center text-sm">
                        Don't have an account? <TextLink href={route('register')}>Sign up</TextLink>
                    </div>
                )}
            </form>
        </AuthLayout>
    );
}
