import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import AppLayout from '@/layouts/app-layout';
import { apiFetch, type ApiEnvelope } from '@/lib/api';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, BookOpen, KeyRound, LifeBuoy, Plus, ShieldCheck, Sparkles, UserCheck, Webhook } from 'lucide-react';
import { useEffect, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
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

interface DashboardState {
    loading: boolean;
    tickets: TicketSummary[];
    ticketsTotal: number | null;
    aiRuns: AiRunSummary[];
    aiRunsTotal: number | null;
    tokensTotal: number | null;
    webhooksTotal: number | null;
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

export default function Dashboard() {
    const { auth, branding } = usePage<SharedData>().props;
    const user = auth.user;

    const [state, setState] = useState<DashboardState>({
        loading: true,
        tickets: [],
        ticketsTotal: null,
        aiRuns: [],
        aiRunsTotal: null,
        tokensTotal: null,
        webhooksTotal: null,
    });

    useEffect(() => {
        const controller = new AbortController();

        async function load() {
            const [ticketsRes, aiRes, tokensRes, webhooksRes] = await Promise.allSettled([
                apiFetch('/api/v1/tickets?per_page=4', { signal: controller.signal }),
                apiFetch('/api/v1/ai/runs?per_page=4', { signal: controller.signal }),
                apiFetch('/api/v1/me/tokens', { signal: controller.signal }),
                apiFetch('/api/v1/webhooks', { signal: controller.signal }),
            ]);

            if (controller.signal.aborted) {
                return;
            }

            let tickets: TicketSummary[] = [];
            let ticketsTotal: number | null = null;
            if (ticketsRes.status === 'fulfilled' && ticketsRes.value.ok) {
                const payload = (await ticketsRes.value.json()) as ApiEnvelope<TicketSummary[]>;
                tickets = payload.data ?? [];
                ticketsTotal = payload.meta?.total ?? tickets.length;
            }

            let aiRuns: AiRunSummary[] = [];
            let aiRunsTotal: number | null = null;
            if (aiRes.status === 'fulfilled' && aiRes.value.ok) {
                const payload = (await aiRes.value.json()) as ApiEnvelope<AiRunSummary[]>;
                aiRuns = payload.data ?? [];
                aiRunsTotal = payload.meta?.total ?? aiRuns.length;
            }

            let tokensTotal: number | null = null;
            if (tokensRes.status === 'fulfilled' && tokensRes.value.ok) {
                const payload = (await tokensRes.value.json()) as ApiEnvelope<TokenSummary[]>;
                tokensTotal = payload.meta?.total ?? payload.data?.length ?? 0;
            }

            let webhooksTotal: number | null = null;
            if (webhooksRes.status === 'fulfilled' && webhooksRes.value.ok) {
                const payload = (await webhooksRes.value.json()) as ApiEnvelope<WebhookSummary[]>;
                webhooksTotal = payload.meta?.total ?? payload.data?.length ?? 0;
            }

            setState({
                loading: false,
                tickets,
                ticketsTotal,
                aiRuns,
                aiRunsTotal,
                tokensTotal,
                webhooksTotal,
            });
        }

        void load();

        return () => controller.abort();
    }, []);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Welcome back{user ? `, ${user.name}` : ''}</h1>
                        <p className="text-muted-foreground text-sm">
                            {branding.name} workspace — overview of your tickets, AI runs, and API integrations.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link href="/ai">
                                <Sparkles className="h-4 w-4" />
                                AI Workspace
                            </Link>
                        </Button>
                        <Button size="sm" asChild>
                            <Link href="/tickets">
                                <Plus className="h-4 w-4" />
                                New Ticket
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="border-border bg-card grid grid-cols-2 divide-x divide-y rounded-xl border sm:grid-cols-4 sm:divide-y-0">
                    <Link href="/tickets" className="hover:bg-muted/40 flex flex-col gap-1 p-4 transition-colors">
                        <span className="text-muted-foreground flex items-center justify-between text-xs font-medium">
                            Support Tickets
                            <LifeBuoy className="h-3.5 w-3.5" />
                        </span>
                        {state.loading ? (
                            <Skeleton className="mt-1 h-7 w-12" />
                        ) : (
                            <span className="text-2xl font-semibold tabular-nums">{state.ticketsTotal ?? '—'}</span>
                        )}
                    </Link>

                    <Link href="/ai" className="hover:bg-muted/40 flex flex-col gap-1 p-4 transition-colors">
                        <span className="text-muted-foreground flex items-center justify-between text-xs font-medium">
                            AI Runs
                            <Sparkles className="h-3.5 w-3.5" />
                        </span>
                        {state.loading ? (
                            <Skeleton className="mt-1 h-7 w-12" />
                        ) : (
                            <span className="text-2xl font-semibold tabular-nums">{state.aiRunsTotal ?? '—'}</span>
                        )}
                    </Link>

                    <Link href="/developer/tokens" className="hover:bg-muted/40 flex flex-col gap-1 p-4 transition-colors">
                        <span className="text-muted-foreground flex items-center justify-between text-xs font-medium">
                            API Tokens
                            <KeyRound className="h-3.5 w-3.5" />
                        </span>
                        {state.loading ? (
                            <Skeleton className="mt-1 h-7 w-12" />
                        ) : state.tokensTotal === null ? (
                            // The API only lists tokens after the identity check, so there may be no number to show.
                            <span className="mt-1 text-sm font-medium">Confirm identity to view</span>
                        ) : (
                            <span className="text-2xl font-semibold tabular-nums">{state.tokensTotal}</span>
                        )}
                    </Link>

                    <Link href="/developer/webhooks" className="hover:bg-muted/40 flex flex-col gap-1 p-4 transition-colors">
                        <span className="text-muted-foreground flex items-center justify-between text-xs font-medium">
                            Webhooks
                            <Webhook className="h-3.5 w-3.5" />
                        </span>
                        {state.loading ? (
                            <Skeleton className="mt-1 h-7 w-12" />
                        ) : (
                            <span className="text-2xl font-semibold tabular-nums">{state.webhooksTotal ?? '—'}</span>
                        )}
                    </Link>
                </div>

                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="flex flex-col gap-6 lg:col-span-2">
                        <section className="border-border bg-card rounded-xl border">
                            <div className="border-border flex items-center justify-between border-b px-5 py-3.5">
                                <h2 className="text-sm font-semibold">Recent Support Tickets</h2>
                                <Link href="/tickets" className="text-primary inline-flex items-center gap-1 text-xs font-medium hover:underline">
                                    View all
                                    <ArrowUpRight className="h-3.5 w-3.5" />
                                </Link>
                            </div>
                            <div className="divide-border divide-y">
                                {state.loading ? (
                                    <div className="space-y-3 p-5">
                                        <Skeleton className="h-5 w-3/4" />
                                        <Skeleton className="h-5 w-2/3" />
                                        <Skeleton className="h-5 w-1/2" />
                                    </div>
                                ) : state.tickets.length === 0 ? (
                                    <div className="p-5 text-sm">
                                        <p className="text-muted-foreground">
                                            No support tickets yet.{' '}
                                            <Link href="/tickets" className="text-primary font-medium hover:underline">
                                                Create your first ticket →
                                            </Link>
                                        </p>
                                    </div>
                                ) : (
                                    state.tickets.map((ticket) => (
                                        <Link
                                            key={ticket.id}
                                            href="/tickets"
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

                        <section className="border-border bg-card rounded-xl border">
                            <div className="border-border flex items-center justify-between border-b px-5 py-3.5">
                                <h2 className="text-sm font-semibold">Recent AI Runs</h2>
                                <Link href="/ai" className="text-primary inline-flex items-center gap-1 text-xs font-medium hover:underline">
                                    Open AI workspace
                                    <ArrowUpRight className="h-3.5 w-3.5" />
                                </Link>
                            </div>
                            <div className="divide-border divide-y">
                                {state.loading ? (
                                    <div className="space-y-3 p-5">
                                        <Skeleton className="h-5 w-3/4" />
                                        <Skeleton className="h-5 w-2/3" />
                                        <Skeleton className="h-5 w-1/2" />
                                    </div>
                                ) : state.aiRuns.length === 0 ? (
                                    <div className="p-5 text-sm">
                                        <p className="text-muted-foreground">
                                            No AI runs yet.{' '}
                                            <Link href="/ai" className="text-primary font-medium hover:underline">
                                                Run a structured prompt →
                                            </Link>
                                        </p>
                                    </div>
                                ) : (
                                    state.aiRuns.map((run) => (
                                        <Link
                                            key={run.id}
                                            href="/ai"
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
                    </div>

                    <div className="flex flex-col gap-6">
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
                                    href="/security/mfa"
                                    className="text-primary inline-flex items-center gap-1.5 text-xs font-medium hover:underline"
                                >
                                    <ShieldCheck className="h-3.5 w-3.5" />
                                    Configure MFA &amp; Passkeys →
                                </Link>
                                <Link
                                    href="/security/account"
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
                                <Link href="/developer/tokens" className="text-primary text-xs font-medium hover:underline">
                                    Manage API tokens →
                                </Link>
                                <Link href="/developer/webhooks" className="text-primary text-xs font-medium hover:underline">
                                    Configure webhooks →
                                </Link>
                                <a href="/docs/api" className="text-primary inline-flex items-center gap-1 text-xs font-medium hover:underline">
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
