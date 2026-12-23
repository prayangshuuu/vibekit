import { Badge } from '@/components/ui/badge';
import { humanize } from '@/lib/format';
import { cn } from '@/lib/utils';

const TONES = {
    success: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300',
    warning: 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
    danger: 'border-red-300 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300',
    neutral: 'text-muted-foreground',
};

const STATUS_TONES: Record<string, keyof typeof TONES> = {
    succeeded: 'success',
    ready: 'success',
    open: 'success',
    accepted: 'success',
    enabled: 'success',
    pending: 'warning',
    queued: 'warning',
    running: 'warning',
    delivering: 'warning',
    high: 'warning',
    failed: 'danger',
    locked: 'danger',
    urgent: 'danger',
};

export function StatusBadge({ status }: { status: string }) {
    return (
        <Badge variant="outline" className={cn('whitespace-nowrap', TONES[STATUS_TONES[status] ?? 'neutral'])}>
            {humanize(status)}
        </Badge>
    );
}
