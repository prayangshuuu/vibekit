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
        <>
            <Head title={document.title} />
            <main className="mx-auto max-w-3xl px-6 py-12">
                <header className="mb-8 border-b pb-4">
                    <h1 className="text-3xl font-semibold tracking-tight">{document.title}</h1>
                    <p className="text-muted-foreground mt-2 text-sm">
                        Version {document.version}
                        {document.published_at ? ` · Published ${new Date(document.published_at).toLocaleDateString()}` : ''}
                    </p>
                </header>
                <article className="prose prose-zinc dark:prose-invert max-w-none" dangerouslySetInnerHTML={{ __html: document.content }} />
            </main>
        </>
    );
}
