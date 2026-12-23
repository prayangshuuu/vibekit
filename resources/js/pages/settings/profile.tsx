import { ErrorNotice } from '@/components/error-notice';
import { FormField } from '@/components/form-field';
import HeadingSmall from '@/components/heading-small';
import { SubmitButton } from '@/components/submit-button';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useApiAction } from '@/hooks/use-api-action';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { apiRequest } from '@/lib/api';
import { isAdmin } from '@/lib/navigation';
import { toast } from '@/lib/toast';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Profile', href: '/account/profile' }];

const refreshUser = () => router.reload({ only: ['auth'] });

function NameForm({ initialName }: { initialName: string }) {
    const [name, setName] = useState(initialName);
    const { run, pending, error } = useApiAction();

    async function submit(event: FormEvent) {
        event.preventDefault();
        const result = await run('name', () => apiRequest('/api/v1/me', { method: 'PATCH', body: { name } }));
        if (result.ok) {
            toast('Name updated.', 'success');
            refreshUser();
        }
    }

    return (
        <form onSubmit={(event) => void submit(event)} className="space-y-4">
            <HeadingSmall title="Name" description="Shown across your account" />
            <ErrorNotice error={error} />
            <FormField id="profile-name" label="Full name" error={error?.field('name')}>
                {(control) => (
                    <Input {...control} autoComplete="name" maxLength={120} required value={name} onChange={(e) => setName(e.target.value)} />
                )}
            </FormField>
            <SubmitButton pending={pending !== null}>Save name</SubmitButton>
        </form>
    );
}

function EmailForm({ currentEmail }: { currentEmail: string }) {
    const [email, setEmail] = useState('');
    const [code, setCode] = useState('');
    const [challengeId, setChallengeId] = useState<string | null>(null);
    const { run, pending, error } = useApiAction();

    async function sendCode(event: FormEvent) {
        event.preventDefault();
        const result = await run('start', () => apiRequest<{ challenge_id: string }>('/api/v1/me/email-change', { method: 'POST', body: { email } }));
        if (result.ok) {
            setCode('');
            setChallengeId(result.data.data.challenge_id);
        }
    }

    async function confirm(event: FormEvent) {
        event.preventDefault();
        const result = await run('confirm', () =>
            apiRequest('/api/v1/me/email-change/confirm', { method: 'POST', body: { challenge_id: challengeId, code } }),
        );
        if (result.ok) {
            toast('Email address updated.', 'success');
            setChallengeId(null);
            setEmail('');
            refreshUser();
        }
    }

    return (
        <section className="space-y-4">
            <HeadingSmall title="Email address" description={`Currently ${currentEmail}`} />
            <ErrorNotice error={error} />
            {challengeId === null ? (
                <form onSubmit={(event) => void sendCode(event)} className="space-y-4">
                    <FormField
                        id="profile-email"
                        label="New email address"
                        hint="We will send a code there to confirm it is yours."
                        error={error?.field('email')}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                type="email"
                                autoComplete="email"
                                maxLength={255}
                                required
                                value={email}
                                onChange={(e) => setEmail(e.target.value)}
                            />
                        )}
                    </FormField>
                    <SubmitButton pending={pending !== null}>Send code</SubmitButton>
                </form>
            ) : (
                <form onSubmit={(event) => void confirm(event)} className="space-y-4">
                    <p className="text-sm" role="status">
                        If <strong>{email}</strong> can be used, a 6-digit code is on its way. Your address changes once you enter it.
                    </p>
                    <FormField id="profile-email-code" label="6-digit code" error={error?.field('code')}>
                        {(control) => (
                            <Input
                                {...control}
                                inputMode="numeric"
                                autoComplete="one-time-code"
                                maxLength={6}
                                required
                                autoFocus
                                value={code}
                                onChange={(e) => setCode(e.target.value)}
                            />
                        )}
                    </FormField>
                    <div className="flex gap-2">
                        <SubmitButton pending={pending !== null}>Confirm email</SubmitButton>
                        <Button type="button" variant="outline" disabled={pending !== null} onClick={() => setChallengeId(null)}>
                            Use another address
                        </Button>
                    </div>
                </form>
            )}
        </section>
    );
}

export default function Profile() {
    const { user } = usePage<SharedData>().props.auth;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Profile" />
            <SettingsLayout>
                <NameForm initialName={user?.name ?? ''} />
                <EmailForm currentEmail={user?.email ?? ''} />
                {!isAdmin(user) && (
                    <p className="text-muted-foreground text-sm">
                        To export your data or delete your account, go to <TextLink href="/security/account">Sessions &amp; Privacy</TextLink>.
                    </p>
                )}
            </SettingsLayout>
        </AppLayout>
    );
}
