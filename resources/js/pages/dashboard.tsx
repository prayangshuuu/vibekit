import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { BookOpen, KeyRound, ShieldCheck, UserCheck } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

export default function Dashboard() {
    const { auth, branding } = usePage<SharedData>().props;
    const user = auth.user;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 rounded-xl p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Welcome back{user ? `, ${user.name}` : ''}</h1>
                    <p className="text-muted-foreground text-sm">
                        {branding.name} workspace — manage your account, security factors, and API integrations.
                    </p>
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">Account Status</CardTitle>
                            <UserCheck className="text-muted-foreground h-4 w-4" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-lg font-semibold">{user?.email_verified_at ? 'Verified' : 'Pending verification'}</div>
                            <p className="text-muted-foreground mt-1 text-xs">{user?.email}</p>
                            <Link href="/security/mfa" className="text-primary mt-3 inline-block text-xs font-medium hover:underline">
                                Manage security →
                            </Link>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">Security &amp; MFA</CardTitle>
                            <ShieldCheck className="text-muted-foreground h-4 w-4" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-lg font-semibold">Authenticator &amp; Sudo</div>
                            <p className="text-muted-foreground mt-1 text-xs">Protect sensitive actions with TOTP and recovery codes.</p>
                            <Link href="/security/mfa" className="text-primary mt-3 inline-block text-xs font-medium hover:underline">
                                Configure MFA →
                            </Link>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">REST API v1</CardTitle>
                            <KeyRound className="text-muted-foreground h-4 w-4" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-lg font-semibold">OpenAPI 3.1</div>
                            <p className="text-muted-foreground mt-1 text-xs">Explore tickets, tokens, webhooks, AI runs, and privacy endpoints.</p>
                            <a href="/docs/api" className="text-primary mt-3 inline-flex items-center gap-1 text-xs font-medium hover:underline">
                                <BookOpen className="h-3 w-3" />
                                Open API docs →
                            </a>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
