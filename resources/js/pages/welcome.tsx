import { Button } from '@/components/ui/button';
import PublicShellLayout from '@/layouts/public-shell-layout';
import { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

export default function Welcome() {
    const { auth, branding } = usePage<SharedData>().props;

    return (
        <PublicShellLayout>
            <Head title={branding?.name ?? 'vibekit'} />
            <section className="border-border bg-card mx-auto max-w-2xl rounded-lg border p-8 shadow-sm">
                <p className="text-muted-foreground text-xs font-medium tracking-wider uppercase">Laravel 12 · PostgreSQL 17 · pgvector · Redis</p>
                <h1 className="mt-2 text-2xl font-semibold tracking-tight">{branding?.name ?? 'vibekit'}</h1>
                <p className="text-muted-foreground mt-3 text-sm leading-relaxed">
                    {branding?.tagline ?? 'Production-ready Laravel 12 starter.'} Shared shell, theme persistence, command palette (⌘K / Ctrl+K), and
                    v1 OpenAPI baseline are active.
                </p>
                <div className="mt-6 flex flex-wrap items-center gap-3">
                    {auth?.user ? (
                        <Button asChild>
                            <Link href="/dashboard">Go to Dashboard</Link>
                        </Button>
                    ) : (
                        <>
                            <Button asChild>
                                <Link href="/login">Log in</Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href="/register">Create account</Link>
                            </Button>
                        </>
                    )}
                </div>
            </section>
        </PublicShellLayout>
    );
}
