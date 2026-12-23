import { Button } from '@/components/ui/button';
import PublicShellLayout from '@/layouts/public-shell-layout';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

interface PendingDocument {
    id: string;
    slug: string | null;
    title: string | null;
    version: string;
    content: string;
}

export default function LegalAccept({ documents }: { documents: PendingDocument[] }) {
    const { post, processing } = useForm({});

    function submit(e: FormEvent) {
        e.preventDefault();
        post('/legal/accept');
    }

    return (
        <PublicShellLayout>
            <Head title="Accept Legal Terms" />
            <div className="mx-auto max-w-3xl">
                <h1 className="text-2xl font-semibold tracking-tight">Updated Legal Terms</h1>
                <p className="text-muted-foreground mt-2 text-sm">
                    Please review and accept the current legal documents to continue using your account.
                </p>

                <div className="mt-6 space-y-6">
                    {documents.map((doc) => (
                        <section key={doc.id} className="rounded-lg border p-6">
                            <h2 className="text-lg font-medium">
                                {doc.title} <span className="text-muted-foreground text-xs">v{doc.version}</span>
                            </h2>
                            <div className="rich-text mt-3 text-sm" dangerouslySetInnerHTML={{ __html: doc.content }} />
                        </section>
                    ))}
                </div>

                <form onSubmit={submit} className="mt-8 flex items-center gap-4">
                    <Button type="submit" disabled={processing}>
                        Accept and continue
                    </Button>
                </form>
            </div>
        </PublicShellLayout>
    );
}
