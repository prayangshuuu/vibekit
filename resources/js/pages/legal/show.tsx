import PublicShellLayout from '@/layouts/public-shell-layout';
import { Head } from '@inertiajs/react';

interface LegalDocumentProps {
    document: {
        slug: string;
        title: string;
        version: string;
        content: string;
        published_at: string | null;
    };
}

export default function LegalShow({ document }: LegalDocumentProps) {
    return (
        <PublicShellLayout>
            <Head title={document.title} />
            <div className="mx-auto max-w-3xl">
                <header className="mb-8 border-b pb-4">
                    <h1 className="text-3xl font-semibold tracking-tight">{document.title}</h1>
                    <p className="text-muted-foreground mt-2 text-sm">
                        Version {document.version}
                        {document.published_at ? ` · Published ${new Date(document.published_at).toLocaleDateString()}` : ''}
                    </p>
                </header>
                <article className="rich-text" dangerouslySetInnerHTML={{ __html: document.content }} />
            </div>
        </PublicShellLayout>
    );
}
