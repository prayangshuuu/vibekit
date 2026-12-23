import { CopyButton } from '@/components/copy-button';
import { Button } from '@/components/ui/button';

/** Shows a secret that the server will never return again. */
export function SecretNotice({ title, value, onDismiss }: { title: string; value: string; onDismiss: () => void }) {
    return (
        <div
            role="status"
            className="rounded-md border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200"
        >
            <p className="font-semibold">{title}</p>
            <p className="mt-1 text-xs">Store it somewhere safe. You will not be able to see it again.</p>
            <code className="mt-3 block rounded bg-black/10 p-2 font-mono text-xs break-all">{value}</code>
            <div className="mt-3 flex gap-2">
                <CopyButton value={value} />
                <Button type="button" size="sm" variant="ghost" onClick={onDismiss}>
                    I have saved it
                </Button>
            </div>
        </div>
    );
}
