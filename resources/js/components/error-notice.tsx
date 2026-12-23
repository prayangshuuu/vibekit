import { Button } from '@/components/ui/button';
import { type ApiRequestError } from '@/lib/api';
import { requestSudo } from '@/lib/sudo';
import { AlertCircle, ShieldCheck } from 'lucide-react';

interface ErrorNoticeProps {
    error: ApiRequestError | null;
    onRetry?: () => void;
}

/** Shows what failed together with the step that resolves it. */
export function ErrorNotice({ error, onRetry }: ErrorNoticeProps) {
    if (!error) {
        return null;
    }

    const needsSudo = error.code === 'sudo_required';
    const Icon = needsSudo ? ShieldCheck : AlertCircle;

    async function confirmThenRetry() {
        if (await requestSudo()) {
            onRetry?.();
        }
    }

    return (
        <div
            role="alert"
            className={
                needsSudo
                    ? 'bg-muted/50 flex flex-wrap items-center gap-3 rounded-md border p-3 text-sm'
                    : 'flex flex-wrap items-center gap-3 rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200'
            }
        >
            <Icon className="size-4 shrink-0" aria-hidden />
            <span className="min-w-0 flex-1">{error.message}</span>
            {error.code === 'unauthenticated' ? (
                <a href="/login" className="font-semibold underline">
                    Sign in
                </a>
            ) : error.code === 'legal_acceptance_required' ? (
                <a href="/legal/accept" className="font-semibold underline">
                    Review terms
                </a>
            ) : error.code === 'csrf_mismatch' ? (
                <Button type="button" size="sm" variant="outline" className="text-foreground" onClick={() => window.location.reload()}>
                    Reload page
                </Button>
            ) : (
                onRetry &&
                error.code !== 'feature_disabled' && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        className="text-foreground"
                        onClick={needsSudo ? () => void confirmThenRetry() : onRetry}
                    >
                        {needsSudo ? 'Confirm identity' : 'Try again'}
                    </Button>
                )
            )}
        </div>
    );
}
