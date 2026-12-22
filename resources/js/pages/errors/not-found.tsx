import { Button } from '@/components/ui/button';
import PublicShellLayout from '@/layouts/public-shell-layout';
import { Head, Link } from '@inertiajs/react';

interface ErrorPageProps {
    requestId?: string;
}

export default function NotFound({ requestId }: ErrorPageProps) {
    return (
        <PublicShellLayout>
            <Head title="Page not found" />
            <div className="mx-auto flex max-w-lg flex-col items-start gap-4 py-16">
                <p className="text-muted-foreground text-xs font-semibold tracking-wider uppercase">404 · Not Found</p>
                <h1 className="text-3xl font-semibold tracking-tight">We could not find that page</h1>
                <p className="text-muted-foreground text-sm">The resource you requested does not exist or is not currently available.</p>
                {requestId && <p className="text-muted-foreground font-mono text-xs">Request ID: {requestId}</p>}
                <Button asChild>
                    <Link href="/">Return home</Link>
                </Button>
            </div>
        </PublicShellLayout>
    );
}
