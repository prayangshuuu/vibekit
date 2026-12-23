import { NavLink } from '@/components/nav-link';
import { Button } from '@/components/ui/button';
import { useModules } from '@/hooks/use-modules';
import PublicShellLayout from '@/layouts/public-shell-layout';
import { homeFor, isAdmin } from '@/lib/navigation';
import { appRoute } from '@/lib/routes';
import { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

export default function Welcome() {
    const { auth, branding, name } = usePage<SharedData>().props;
    const isOn = useModules();
    const appName = branding?.name || name;

    return (
        <PublicShellLayout>
            <Head title={appName} />
            <section className="border-border bg-card mx-auto max-w-2xl rounded-lg border p-8 shadow-sm">
                <p className="text-muted-foreground text-xs font-medium tracking-wider uppercase">Laravel 12 · PostgreSQL 17 · pgvector · Redis</p>
                <h1 className="mt-2 text-2xl font-semibold tracking-tight">{appName}</h1>
                <p className="text-muted-foreground mt-3 text-sm leading-relaxed">
                    {branding?.tagline ?? ''} Shared shell, theme persistence, command palette (⌘K / Ctrl+K), and v1 OpenAPI baseline are active.
                </p>
                <div className="mt-6 flex flex-wrap items-center gap-3">
                    {auth?.user ? (
                        <Button asChild>
                            <NavLink href={homeFor(auth.user)}>{isAdmin(auth.user) ? 'Go to Admin' : 'Go to Dashboard'}</NavLink>
                        </Button>
                    ) : (
                        <>
                            <Button asChild>
                                <Link href={appRoute('login')}>Log in</Link>
                            </Button>
                            {isOn('registrations') && (
                                <Button variant="outline" asChild>
                                    <Link href={appRoute('register')}>Create account</Link>
                                </Button>
                            )}
                        </>
                    )}
                </div>
            </section>
        </PublicShellLayout>
    );
}
