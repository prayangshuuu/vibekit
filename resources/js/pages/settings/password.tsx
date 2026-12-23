import { ErrorNotice } from '@/components/error-notice';
import { FormField } from '@/components/form-field';
import HeadingSmall from '@/components/heading-small';
import { SubmitButton } from '@/components/submit-button';
import { Input } from '@/components/ui/input';
import { useApiAction } from '@/hooks/use-api-action';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { apiRequest } from '@/lib/api';
import { toast } from '@/lib/toast';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Password', href: '/security/password' }];

export default function Password() {
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');
    const [revokeOthers, setRevokeOthers] = useState(true);
    const { run, pending, error } = useApiAction();

    async function submit(event: FormEvent) {
        event.preventDefault();
        const result = await run('password', () =>
            apiRequest('/api/v1/me/password', {
                method: 'POST',
                body: { password, password_confirmation: confirmation, revoke_other_sessions: revokeOthers },
            }),
        );
        if (result.ok) {
            toast('Password updated.', 'success');
            setPassword('');
            setConfirmation('');
        }
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Password" />
            <SettingsLayout>
                <form onSubmit={(event) => void submit(event)} className="space-y-6">
                    <HeadingSmall title="Update password" description="Use a long password that you do not use anywhere else" />
                    <ErrorNotice error={error} />
                    <FormField id="new-password" label="New password" error={error?.field('password')}>
                        {(control) => (
                            <Input
                                {...control}
                                type="password"
                                autoComplete="new-password"
                                required
                                value={password}
                                onChange={(e) => setPassword(e.target.value)}
                            />
                        )}
                    </FormField>
                    <FormField id="new-password-confirmation" label="Confirm new password" error={error?.field('password_confirmation')}>
                        {(control) => (
                            <Input
                                {...control}
                                type="password"
                                autoComplete="new-password"
                                required
                                value={confirmation}
                                onChange={(e) => setConfirmation(e.target.value)}
                            />
                        )}
                    </FormField>
                    <label className="flex items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="accent-primary mt-0.5 size-4"
                            checked={revokeOthers}
                            onChange={(e) => setRevokeOthers(e.target.checked)}
                        />
                        <span>
                            Sign out other sessions and revoke all API tokens
                            <span className="text-muted-foreground block text-xs">Recommended if someone else may know your password.</span>
                        </span>
                    </label>
                    <SubmitButton pending={pending !== null}>Update password</SubmitButton>
                </form>
            </SettingsLayout>
        </AppLayout>
    );
}
