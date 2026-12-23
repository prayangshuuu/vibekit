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
    const offers = [isOn('tickets') && 'get support', isOn('ai') && 'run AI prompts', isOn('referrals') && 'invite friends'].filter(
        (offer) => offer !== false,
    );
    const listed = offers.join(', ');

    return (
        <PublicShellLayout>
            <Head title={appName} />
            <section className="border-border bg-card mx-auto max-w-2xl rounded-lg border p-8 shadow-sm">
                <h1 className="text-3xl font-semibold tracking-tight text-balance">{branding?.tagline || appName}</h1>
                <p className="text-muted-foreground mt-3 leading-relaxed">
                    {offers.length > 0 ? `Sign in to ${listed}, and manage your account in one place.` : 'Sign in to manage your account.'}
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
