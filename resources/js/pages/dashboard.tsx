import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useApiResource } from '@/hooks/use-api-resource';
import { useModules } from '@/hooks/use-modules';
import AppLayout from '@/layouts/app-layout';
import { API_ENDPOINTS, appRoute } from '@/lib/routes';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, BookOpen, KeyRound, LifeBuoy, Plus, ShieldCheck, Sparkles, UserCheck, Webhook } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: appRoute('dashboard'),
    },
];

interface TicketSummary {
    id: string;
    subject: string;
    status: string;
    priority: string;
    created_at: string;
}

interface AiRunSummary {
    id: string;
    model: string;
    status: string;
    total_tokens?: number | null;
    cache_hit?: boolean;
    created_at: string;
}

interface TokenSummary {
    id: string;
}

interface WebhookSummary {
    id: string;
}

function statusBadgeVariant(status: string): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (status) {
        case 'succeeded':
        case 'resolved':
            return 'default';
        case 'failed':
            return 'destructive';
        case 'closed':
            return 'outline';
        default:
            return 'secondary';
    }
}

function resourceTotal<T>(data: T[] | null, total: number | undefined, error: unknown): number | null {
    if (error !== null || data === null) {
        return null;
    }

    return total ?? data.length;
}

export default function Dashboard() {
    const { auth, branding } = usePage<SharedData>().props;
    const user = auth.user;
    const isOn = useModules();
    const ticketsOn = isOn('tickets');
    const aiOn = isOn('ai');

    const ticketsRes = useApiResource<TicketSummary[]>(ticketsOn ? API_ENDPOINTS.ticketsSummary : null);
    const aiRes = useApiResource<AiRunSummary[]>(aiOn ? API_ENDPOINTS.aiRunsSummary : null);
    const tokensRes = useApiResource<TokenSummary[]>(API_ENDPOINTS.tokens);
    const webhooksRes = useApiResource<WebhookSummary[]>(API_ENDPOINTS.webhooks);

    const tickets = ticketsRes.data ?? [];
    const aiRuns = aiRes.data ?? [];
    const ticketsTotal = resourceTotal(ticketsRes.data, ticketsRes.meta?.total, ticketsRes.error);
    const aiRunsTotal = resourceTotal(aiRes.data, aiRes.meta?.total, aiRes.error);
    const tokensTotal = resourceTotal(tokensRes.data, tokensRes.meta?.total, tokensRes.error);
    const webhooksTotal = resourceTotal(webhooksRes.data, webhooksRes.meta?.total, webhooksRes.error);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Welcome back{user ? `, ${user.name}` : ''}</h1>
                        <p className="text-muted-foreground text-sm">{branding.name} workspace — overview of your account and integrations.</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {aiOn && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={appRoute('ai.index')}>
                                    <Sparkles className="h-4 w-4" />
                                    AI Workspace
                                </Link>
                            </Button>
                        )}
                        {ticketsOn && (
                            <Button size="sm" asChild>
                                <Link href={appRoute('tickets.index')}>
                                    <Plus className="h-4 w-4" />
                                    New Ticket
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <div className="border-border bg-card grid grid-cols-2 divide-x divide-y rounded-xl border sm:auto-cols-fr sm:grid-flow-col sm:grid-cols-none sm:divide-y-0 [&>:last-child:nth-child(odd)]:col-span-2 sm:[&>:last-child:nth-child(odd)]:col-span-1">
                    {ticketsOn && (
                        <Link href={appRoute('tickets.index')} className="hover:bg-muted/40 flex flex-col gap-1 p-4 transition-colors">
                            <span className="text-muted-foreground flex items-center justify-between text-xs font-medium">
                                Support Tickets
                                <LifeBuoy className="h-3.5 w-3.5" />
                            </span>
                            {ticketsRes.loading ? (
                                <Skeleton className="mt-1 h-7 w-12" />
                            ) : (
                                <span className="text-2xl font-semibold tabular-nums">{ticketsTotal ?? '—'}</span>
                            )}
                        </Link>
                    )}

                    {aiOn && (
                        <Link href={appRoute('ai.index')} className="hover:bg-muted/40 flex flex-col gap-1 p-4 transition-colors">
                            <span className="text-muted-foreground flex items-center justify-between text-xs font-medium">
                                AI Runs
                                <Sparkles className="h-3.5 w-3.5" />
                            </span>
                            {aiRes.loading ? (
                                <Skeleton className="mt-1 h-7 w-12" />
                            ) : (
                                <span className="text-2xl font-semibold tabular-nums">{aiRunsTotal ?? '—'}</span>
                            )}
                        </Link>
                    )}

                    <Link href={appRoute('developer.tokens')} className="hover:bg-muted/40 flex flex-col gap-1 p-4 transition-colors">
                        <span className="text-muted-foreground flex items-center justify-between text-xs font-medium">
                            API Tokens
                            <KeyRound className="h-3.5 w-3.5" />
                        </span>
                        {tokensRes.loading ? (
                            <Skeleton className="mt-1 h-7 w-12" />
                        ) : tokensTotal === null ? (
                            // The API only lists tokens after the identity check, so there may be no number to show.
                            <span className="mt-1 text-sm font-medium">Confirm identity to view</span>
                        ) : (
                            <span className="text-2xl font-semibold tabular-nums">{tokensTotal}</span>
                        )}
                    </Link>

                    <Link href={appRoute('developer.webhooks')} className="hover:bg-muted/40 flex flex-col gap-1 p-4 transition-colors">
                        <span className="text-muted-foreground flex items-center justify-between text-xs font-medium">
                            Webhooks
                            <Webhook className="h-3.5 w-3.5" />
                        </span>
                        {webhooksRes.loading ? (
                            <Skeleton className="mt-1 h-7 w-12" />
                        ) : (
                            <span className="text-2xl font-semibold tabular-nums">{webhooksTotal ?? '—'}</span>
                        )}
                    </Link>
                </div>

                <div className={cn('grid gap-6', (ticketsOn || aiOn) && 'lg:grid-cols-3')}>
                    <div className={cn('flex flex-col gap-6 lg:col-span-2', !ticketsOn && !aiOn && 'hidden')}>
                        {ticketsOn && (
                            <section className="border-border bg-card rounded-xl border">
                                <div className="border-border flex items-center justify-between border-b px-5 py-3.5">
                                    <h2 className="text-sm font-semibold">Recent Support Tickets</h2>
                                    <Link
                                        href={appRoute('tickets.index')}
                                        className="text-primary inline-flex items-center gap-1 text-xs font-medium hover:underline"
                                    >
                                        View all
                                        <ArrowUpRight className="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                                <div className="divide-border divide-y">
                                    {ticketsRes.loading ? (
                                        <div className="space-y-3 p-5">
                                            <Skeleton className="h-5 w-3/4" />
                                            <Skeleton className="h-5 w-2/3" />
                                            <Skeleton className="h-5 w-1/2" />
                                        </div>
                                    ) : tickets.length === 0 ? (
                                        <div className="p-5 text-sm">
                                            <p className="text-muted-foreground">
                                                No support tickets yet.{' '}
                                                <Link href={appRoute('tickets.index')} className="text-primary font-medium hover:underline">
                                                    Create your first ticket →
                                                </Link>
                                            </p>
                                        </div>
                                    ) : (
                                        tickets.map((ticket) => (
                                            <Link
                                                key={ticket.id}
                                                href={appRoute('tickets.index')}
                                                className="hover:bg-muted/40 flex items-center justify-between gap-4 px-5 py-3 transition-colors"
                                            >
                                                <div className="min-w-0">
                                                    <p className="truncate text-sm font-medium">{ticket.subject}</p>
                                                    <p className="text-muted-foreground text-xs">
                                                        #{ticket.id} · Priority: {ticket.priority}
                                                    </p>
                                                </div>
                                                <Badge variant={statusBadgeVariant(ticket.status)} className="shrink-0 capitalize">
                                                    {ticket.status.replaceAll('_', ' ')}
                                                </Badge>
                                            </Link>
                                        ))
                                    )}
                                </div>
                            </section>
                        )}

                        {aiOn && (
                            <section className="border-border bg-card rounded-xl border">
                                <div className="border-border flex items-center justify-between border-b px-5 py-3.5">
                                    <h2 className="text-sm font-semibold">Recent AI Runs</h2>
                                    <Link
                                        href={appRoute('ai.index')}
                                        className="text-primary inline-flex items-center gap-1 text-xs font-medium hover:underline"
                                    >
                                        Open AI workspace
                                        <ArrowUpRight className="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                                <div className="divide-border divide-y">
                                    {aiRes.loading ? (
                                        <div className="space-y-3 p-5">
                                            <Skeleton className="h-5 w-3/4" />
                                            <Skeleton className="h-5 w-2/3" />
                                            <Skeleton className="h-5 w-1/2" />
                                        </div>
                                    ) : aiRuns.length === 0 ? (
                                        <div className="p-5 text-sm">
                                            <p className="text-muted-foreground">
                                                No AI runs yet.{' '}
                                                <Link href={appRoute('ai.index')} className="text-primary font-medium hover:underline">
                                                    Run a structured prompt →
                                                </Link>
                                            </p>
                                        </div>
                                    ) : (
                                        aiRuns.map((run) => (
                                            <Link
                                                key={run.id}
                                                href={appRoute('ai.index')}
                                                className="hover:bg-muted/40 flex items-center justify-between gap-4 px-5 py-3 transition-colors"
                                            >
                                                <div className="min-w-0">
                                                    <p className="truncate text-sm font-medium">{run.model}</p>
                                                    <p className="text-muted-foreground text-xs tabular-nums">
                                                        Run #{run.id}
                                                        {typeof run.total_tokens === 'number' ? ` · ${run.total_tokens} tokens` : ''}
                                                        {run.cache_hit ? ' · cached' : ''}
                                                    </p>
                                                </div>
                                                <Badge variant={statusBadgeVariant(run.status)} className="shrink-0 capitalize">
                                                    {run.status}
                                                </Badge>
                                            </Link>
                                        ))
                                    )}
                                </div>
                            </section>
                        )}
                    </div>

                    <div className={cn('grid gap-6', !ticketsOn && !aiOn ? 'md:grid-cols-2' : 'content-start')}>
                        <section className="border-border bg-card rounded-xl border p-5">
                            <div className="flex items-center justify-between">
                                <h2 className="text-sm font-semibold">Account &amp; Security</h2>
                                <UserCheck className="text-muted-foreground h-4 w-4" />
                            </div>
                            <dl className="mt-4 space-y-2.5 text-sm">
                                <div className="flex items-center justify-between gap-2">
                                    <dt className="text-muted-foreground">Email</dt>
                                    <dd className="truncate font-medium">{user?.email ?? '—'}</dd>
                                </div>
                                <div className="flex items-center justify-between gap-2">
                                    <dt className="text-muted-foreground">Verification</dt>
                                    <dd>
                                        <Badge variant={user?.email_verified_at ? 'default' : 'secondary'}>
                                            {user?.email_verified_at ? 'Verified' : 'Unverified'}
                                        </Badge>
                                    </dd>
                                </div>
                            </dl>
                            <div className="border-border mt-4 flex flex-col gap-2 border-t pt-4">
                                <Link
                                    href={appRoute('security.mfa')}
                                    className="text-primary inline-flex items-center gap-1.5 text-xs font-medium hover:underline"
                                >
                                    <ShieldCheck className="h-3.5 w-3.5" />
                                    Configure MFA &amp; Passkeys →
                                </Link>
                                <Link
                                    href={appRoute('security.account')}
                                    className="text-primary inline-flex items-center gap-1.5 text-xs font-medium hover:underline"
                                >
                                    <UserCheck className="h-3.5 w-3.5" />
                                    Sessions, Exports &amp; Privacy →
                                </Link>
                            </div>
                        </section>

                        <section className="border-border bg-card rounded-xl border p-5">
                            <div className="flex items-center justify-between">
                                <h2 className="text-sm font-semibold">Developer Surface</h2>
                                <BookOpen className="text-muted-foreground h-4 w-4" />
                            </div>
                            <p className="text-muted-foreground mt-2 text-xs leading-relaxed">
                                Manage scoped Sanctum API tokens, HMAC-signed webhook endpoints, and inspect the OpenAPI 3.1 contract.
                            </p>
                            <div className="mt-4 flex flex-col gap-2">
                                <Link href={appRoute('developer.tokens')} className="text-primary text-xs font-medium hover:underline">
                                    Manage API tokens →
                                </Link>
                                <Link href={appRoute('developer.webhooks')} className="text-primary text-xs font-medium hover:underline">
                                    Configure webhooks →
                                </Link>
                                <a
                                    href={appRoute('api.docs.ui')}
                                    className="text-primary inline-flex items-center gap-1 text-xs font-medium hover:underline"
                                >
                                    OpenAPI 3.1 docs
                                    <ArrowUpRight className="h-3.5 w-3.5" />
                                </a>
                            </div>
                        </section>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
