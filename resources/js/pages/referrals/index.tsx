import { CopyButton } from '@/components/copy-button';
import { DateTime } from '@/components/date-time';
import { ErrorNotice } from '@/components/error-notice';
import { FormField } from '@/components/form-field';
import { pagedPath, Pagination } from '@/components/pagination';
import { ResourceView } from '@/components/resource-view';
import { StatusBadge } from '@/components/status-badge';
import { SubmitButton } from '@/components/submit-button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useApiAction } from '@/hooks/use-api-action';
import { useApiResource } from '@/hooks/use-api-resource';
import WorkspacePage from '@/layouts/workspace-page';
import { apiRequest } from '@/lib/api';
import { toast } from '@/lib/toast';
import { type FormEvent, useState } from 'react';

interface ReferralSummary {
    code: string;
    url: string;
    clicks: number;
    signups: number;
    qualified: number;
    rewarded: number;
}

interface InviteItem {
    id: string;
    email_masked: string;
    status: string;
    expires_at: string;
}

const INVITES_PATH = '/api/v1/referrals/invites';

export default function ReferralsPage() {
    const [page, setPage] = useState(1);
    const [email, setEmail] = useState('');
    const summary = useApiResource<ReferralSummary>('/api/v1/referrals/me');
    const unavailable = summary.error?.code === 'feature_disabled';
    const invites = useApiResource<InviteItem[]>(summary.data ? pagedPath(INVITES_PATH, page) : null);
    const { run, pending, error } = useApiAction();

    async function handleInvite(event: FormEvent) {
        event.preventDefault();
        const result = await run('invite', () => apiRequest(INVITES_PATH, { method: 'POST', body: { email } }));
        if (result.ok) {
            // The API does not reveal whether an address is eligible, so neither does this message.
            toast('Request received. If this address can be invited, an email is on its way.', 'success');
            setEmail('');
            await invites.reload();
        }
    }

    return (
        <WorkspacePage title="Referrals" description="Share your link and track who joins." href="/referrals">
            <Card>
                <CardHeader>
                    <CardTitle>Your referral link</CardTitle>
                </CardHeader>
                <CardContent>
                    <ResourceView resource={summary}>
                        {(data) => (
                            <div className="space-y-4">
                                <div className="flex flex-wrap items-center gap-3">
                                    <code className="bg-muted min-w-0 rounded px-3 py-2 font-mono text-sm break-all">{data.url}</code>
                                    <CopyButton value={data.url} label="Copy link" />
                                </div>
                                <dl className="flex flex-wrap gap-x-8 gap-y-2 text-sm">
                                    {(
                                        [
                                            ['Clicks', data.clicks],
                                            ['Sign-ups', data.signups],
                                            ['Qualified', data.qualified],
                                            ['Rewarded', data.rewarded],
                                        ] as const
                                    ).map(([label, value]) => (
                                        <div key={label} className="flex items-baseline gap-2">
                                            <dt className="text-muted-foreground">{label}:</dt>
                                            <dd className="text-lg font-semibold tabular-nums">{value}</dd>
                                        </div>
                                    ))}
                                </dl>
                            </div>
                        )}
                    </ResourceView>
                </CardContent>
            </Card>

            {!unavailable && summary.data && (
                <div className="grid items-start gap-6 lg:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle>Invite by email</CardTitle>
                            <CardDescription>We will send your referral link for you.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={(event) => void handleInvite(event)} className="space-y-4">
                                <ErrorNotice error={error} />
                                <FormField id="invite-email" label="Email" error={error?.field('email')}>
                                    {(control) => (
                                        <Input
                                            {...control}
                                            type="email"
                                            maxLength={255}
                                            required
                                            value={email}
                                            onChange={(e) => setEmail(e.target.value)}
                                        />
                                    )}
                                </FormField>
                                <SubmitButton pending={pending !== null} className="w-full">
                                    Send invite
                                </SubmitButton>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle>Sent invites</CardTitle>
                            <CardDescription>Addresses are partly hidden for privacy.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <ResourceView resource={invites} empty="No invites sent yet.">
                                {(items) => (
                                    <ul className="divide-y rounded-md border">
                                        {items.map((invite) => (
                                            <li key={invite.id} className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
                                                <div>
                                                    <p className="font-medium break-all">{invite.email_masked}</p>
                                                    <p className="text-muted-foreground text-xs">
                                                        Expires: <DateTime value={invite.expires_at} />
                                                    </p>
                                                </div>
                                                <StatusBadge status={invite.status} />
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </ResourceView>
                            <Pagination meta={invites.meta} label="Invites" onChange={setPage} />
                        </CardContent>
                    </Card>
                </div>
            )}
        </WorkspacePage>
    );
}
