import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { apiFetch } from '@/lib/api';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { FormEvent, useCallback, useEffect, useState } from 'react';

interface AiRunItem {
    id: string;
    prompt_key?: string;
    model: string;
    status: string;
    cache_hit: boolean;
    input_tokens: number;
    output_tokens: number;
    result: Record<string, unknown> | null;
    error_code: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'AI Runs', href: '/ai' },
];

export default function AiRunsPage() {
    const [runs, setRuns] = useState<AiRunItem[]>([]);
    const [promptKey, setPromptKey] = useState('support.triage');
    const [inputText, setInputText] = useState('');
    const [error, setError] = useState<string | null>(null);

    const load = useCallback(async () => {
        const res = await apiFetch('/api/v1/ai/runs');
        if (res.ok) {
            const json = (await res.json()) as { data: AiRunItem[] };
            setRuns(json.data);
        } else {
            const err = (await res.json().catch(() => null)) as { error?: { message?: string } } | null;
            setError(err?.error?.message ?? 'AI runs are currently unavailable.');
        }
    }, []);

    useEffect(() => {
        void load();
    }, [load]);

    async function handleSubmit(e: FormEvent) {
        e.preventDefault();
        setError(null);
        const res = await apiFetch('/api/v1/ai/runs', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Idempotency-Key': `ui-${Date.now()}`,
            },
            body: JSON.stringify({ prompt_key: promptKey, input: inputText }),
        });

        if (!res.ok) {
            const err = (await res.json().catch(() => null)) as { error?: { message?: string } } | null;
            setError(err?.error?.message ?? 'Failed to submit AI run.');
            return;
        }

        setInputText('');
        await load();
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="AI Runs" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                {error && (
                    <div className="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        {error}
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle>Run Published Prompt</CardTitle>
                            <CardDescription>Executes structured JSON runs with token budget enforcement.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="ai-prompt-key">Prompt Key</Label>
                                    <Input id="ai-prompt-key" value={promptKey} onChange={(e) => setPromptKey(e.target.value)} required />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="ai-input">Input</Label>
                                    <textarea
                                        id="ai-input"
                                        rows={4}
                                        className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                                        value={inputText}
                                        onChange={(e) => setInputText(e.target.value)}
                                        required
                                    />
                                </div>
                                <Button type="submit" className="w-full">
                                    Submit Run
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-2">
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div>
                                <CardTitle>Recent Runs</CardTitle>
                                <CardDescription>Structured outputs and token metering.</CardDescription>
                            </div>
                            <Button type="button" variant="outline" size="sm" onClick={() => void load()}>
                                Refresh
                            </Button>
                        </CardHeader>
                        <CardContent>
                            {runs.length === 0 ? (
                                <p className="text-muted-foreground text-sm">No AI runs yet.</p>
                            ) : (
                                <ul className="space-y-3">
                                    {runs.map((r) => (
                                        <li key={r.id} className="rounded-md border p-3 text-sm">
                                            <div className="flex items-center justify-between">
                                                <span className="font-medium">
                                                    Run #{r.id} · {r.model}
                                                </span>
                                                <div className="flex gap-2">
                                                    {r.cache_hit && <Badge variant="secondary">cache</Badge>}
                                                    <Badge>{r.status}</Badge>
                                                </div>
                                            </div>
                                            <div className="text-muted-foreground mt-1 text-xs">
                                                Tokens: {r.input_tokens} in / {r.output_tokens} out
                                                {r.error_code ? ` · Error: ${r.error_code}` : ''}
                                            </div>
                                            {r.result && (
                                                <pre className="bg-muted mt-2 overflow-x-auto rounded p-2 text-xs">
                                                    {JSON.stringify(r.result, null, 2)}
                                                </pre>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
