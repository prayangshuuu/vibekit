import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import { FormField } from '@/components/form-field';
import { OAuthButtons } from '@/components/oauth-buttons';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTurnstile } from '@/hooks/use-turnstile';
import AuthLayout from '@/layouts/auth-layout';

type RegisterForm = {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
};

interface RegisterProps {
    oauthProviders?: string[];
    turnstileSiteKey?: string | null;
}

export default function Register({ oauthProviders = [], turnstileSiteKey = null }: RegisterProps) {
    const turnstile = useTurnstile(turnstileSiteKey, 'register');
    const { data, setData, post, transform, processing, errors, reset } = useForm<RegisterForm>({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        transform(turnstile.addToken);
        post(route('register'), {
            onFinish: () => {
                reset('password', 'password_confirmation');
                turnstile.reset();
            },
        });
    };

    return (
        <AuthLayout title="Create an account" description="Enter your details below to create your account">
            <Head title="Register" />
            <form className="flex flex-col gap-6" onSubmit={submit}>
                <div className="grid gap-6">
                    <FormField id="name" label="Name" error={errors.name}>
                        {(control) => (
                            <Input
                                {...control}
                                type="text"
                                required
                                autoFocus
                                autoComplete="name"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                disabled={processing}
                                placeholder="Full name"
                            />
                        )}
                    </FormField>

                    <FormField id="email" label="Email address" error={errors.email}>
                        {(control) => (
                            <Input
                                {...control}
                                type="email"
                                required
                                autoComplete="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                disabled={processing}
                                placeholder="email@example.com"
                            />
                        )}
                    </FormField>

                    <FormField id="password" label="Password" error={errors.password}>
                        {(control) => (
                            <Input
                                {...control}
                                type="password"
                                required
                                autoComplete="new-password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                disabled={processing}
                                placeholder="Password"
                            />
                        )}
                    </FormField>

                    <FormField id="password_confirmation" label="Confirm password" error={errors.password_confirmation}>
                        {(control) => (
                            <Input
                                {...control}
                                type="password"
                                required
                                autoComplete="new-password"
                                value={data.password_confirmation}
                                onChange={(e) => setData('password_confirmation', e.target.value)}
                                disabled={processing}
                                placeholder="Confirm password"
                            />
                        )}
                    </FormField>

                    {turnstile.widget(errors)}

                    <Button type="submit" className="mt-2 w-full" disabled={processing || !turnstile.ready}>
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Create account
                    </Button>
                    <OAuthButtons providers={oauthProviders} />
                </div>

                <div className="text-muted-foreground text-center text-sm">
                    Already have an account? <TextLink href={route('login')}>Log in</TextLink>
                </div>
            </form>
        </AuthLayout>
    );
}
