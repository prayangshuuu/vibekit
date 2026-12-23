import { ErrorNotice } from '@/components/error-notice';
import { FormField } from '@/components/form-field';
import { pagedPath, Pagination } from '@/components/pagination';
import { ResourceView } from '@/components/resource-view';
import { StatusBadge } from '@/components/status-badge';
import { SubmitButton } from '@/components/submit-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { useApiAction } from '@/hooks/use-api-action';
import { useApiResource } from '@/hooks/use-api-resource';
import WorkspacePage from '@/layouts/workspace-page';
import { apiRequest } from '@/lib/api';
import { humanize } from '@/lib/format';
import { cn, queryParam } from '@/lib/utils';
import { type ApiSchemas } from '@/types';
import { usePage } from '@inertiajs/react';
import { type FormEvent, useCallback, useRef, useState } from 'react';

type AiRunItem = ApiSchemas['AiRunResource'];

const RUNS_PATH = '/api/v1/ai/runs';

const hasActiveRun = (runs: AiRunItem[]) => runs.some((run) => run.status === 'queued' || run.status === 'running');

function newIdempotencyKey(): string {
    return `ui-${Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('')}`;
}

interface Prompt {
    key: string;
    name: string;
}

export default function AiRunsPage({ prompts = [] }: { prompts?: Prompt[] }) {
    const [page, setPage] = useState(1);
    const linkedId = queryParam(usePage().url, 'run');
    const showLinked = useCallback((element: HTMLLIElement | null) => element?.scrollIntoView?.({ block: 'center' }), []);
    const [promptKey, setPromptKey] = useState(prompts[0]?.key ?? '');
    const [inputText, setInputText] = useState('');
    const runs = useApiResource<AiRunItem[]>(pagedPath(RUNS_PATH, page), { pollWhile: hasActiveRun });
    const { run, pending, error } = useApiAction();

    // Resubmitting the same input after a dropped connection must not start and bill a second run.
    const submission = useRef<{ content: string; key: string } | null>(null);

    async function handleSubmit(event: FormEvent) {
        event.preventDefault();
        const body = { prompt_key: promptKey, input: inputText };
        const content = JSON.stringify(body);
        if (submission.current?.content !== content) {
            submission.current = { content, key: newIdempotencyKey() };
        }
        const { key } = submission.current;

        const result = await run('submit', () => apiRequest(RUNS_PATH, { method: 'POST', headers: { 'Idempotency-Key': key }, body }));
        if (result.ok) {
            submission.current = null;
            setInputText('');
            if (page === 1) {
                await runs.reload();
            } else {
                setPage(1);
            }
        }
    }

    return (
        <WorkspacePage title="AI Runs" description="Run a published prompt and review its structured output." href="/ai">
            <div className="grid items-start gap-6 lg:grid-cols-3">
                <Card>
                    <CardHeader>
                        <CardTitle>New run</CardTitle>
                        <CardDescription>Each run counts towards your daily token budget.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {prompts.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No prompts yet. An administrator has to publish one first.</p>
                        ) : (
                            <form onSubmit={(event) => void handleSubmit(event)} className="space-y-4">
                                <ErrorNotice error={error} />
                                <FormField id="ai-prompt-key" label="Prompt" error={error?.field('prompt_key')}>
                                    {(control) => (
                                        <NativeSelect {...control} value={promptKey} onChange={(e) => setPromptKey(e.target.value)} required>
                                            {prompts.map((prompt) => (
                                                <option key={prompt.key} value={prompt.key}>
                                                    {prompt.name}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    )}
                                </FormField>
                                <FormField id="ai-input" label="Input" error={error?.field('input')}>
                                    {(control) => (
                                        <Textarea
                                            {...control}
                                            rows={5}
                                            value={inputText}
                                            onChange={(e) => setInputText(e.target.value)}
                                            maxLength={8000}
                                            required
                                        />
                                    )}
                                </FormField>
                                <SubmitButton pending={pending !== null} className="w-full">
                                    Submit run
                                </SubmitButton>
                            </form>
                        )}
                    </CardContent>
                </Card>

                <Card className="lg:col-span-2">
                    <CardHeader className="flex flex-row items-start justify-between gap-4">
                        <div className="space-y-1.5">
                            <CardTitle>Recent runs</CardTitle>
                            <CardDescription>Active runs refresh automatically.</CardDescription>
                        </div>
                        <Button type="button" variant="outline" size="sm" disabled={runs.loading} onClick={() => void runs.reload()}>
                            Refresh
                        </Button>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <ResourceView resource={runs} empty="No AI runs yet. Submit your first one.">
                            {(items) => (
                                <ul className="space-y-3">
                                    {items.map((item) => (
                                        <li
                                            key={item.id}
                                            ref={item.id === linkedId ? showLinked : undefined}
                                            className={cn('rounded-md border p-3 text-sm', item.id === linkedId && 'border-ring')}
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="font-medium">
                                                    Run #{item.id} <span className="text-muted-foreground font-normal">· {item.model}</span>
                                                </span>
                                                <div className="flex gap-2">
                                                    {item.cache_hit && <Badge variant="secondary">Cached</Badge>}
                                                    <StatusBadge status={item.status} />
                                                </div>
                                            </div>
                                            <p className="text-muted-foreground mt-1 text-xs">
                                                Tokens: {item.input_tokens ?? 0} in / {item.output_tokens ?? 0} out
                                                {item.error_code && ` · ${humanize(item.error_code)}`}
                                            </p>
                                            {item.result && (
                                                <pre
                                                    tabIndex={0}
                                                    aria-label={`Result of run #${item.id}`}
                                                    role="region"
                                                    className="bg-muted mt-2 overflow-x-auto rounded p-2 text-xs"
                                                >
                                                    {JSON.stringify(item.result, null, 2)}
                                                </pre>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </ResourceView>
                        <Pagination meta={runs.meta} label="AI runs" onChange={setPage} />
                    </CardContent>
                </Card>
            </div>
        </WorkspacePage>
    );
}
