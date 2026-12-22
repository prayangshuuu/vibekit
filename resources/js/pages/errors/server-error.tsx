import { Button } from '@/components/ui/button';
import PublicShellLayout from '@/layouts/public-shell-layout';
import { Head, Link } from '@inertiajs/react';

interface ErrorPageProps {
    requestId?: string;
}

export default function ServerError({ requestId }: ErrorPageProps) {
    return (
        <PublicShellLayout>
            <Head title="Server error" />
            <div className="mx-auto flex max-w-lg flex-col items-start gap-4 py-16">
                <p className="text-muted-foreground text-xs font-semibold tracking-wider uppercase">500 · Server Error</p>
                <h1 className="text-3xl font-semibold tracking-tight">Something went wrong</h1>
                <p className="text-muted-foreground text-sm">An unexpected error occurred while processing your request. Please try again shortly.</p>
                {requestId && <p className="text-muted-foreground font-mono text-xs">Request ID: {requestId}</p>}
                <Button asChild>
                    <Link href="/">Return home</Link>
                </Button>
            </div>
        </PublicShellLayout>
    );
}
