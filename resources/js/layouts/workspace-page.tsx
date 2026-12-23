import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import { type ReactNode } from 'react';

interface WorkspacePageProps {
    title: string;
    description: string;
    href: string;
    children: ReactNode;
}

export default function WorkspacePage({ title, description, href, children }: WorkspacePageProps) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title, href },
            ]}
        >
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header>
                    <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">{description}</p>
                </header>
                {children}
            </div>
        </AppLayout>
    );
}
