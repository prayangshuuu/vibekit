import { Badge } from '@/components/ui/badge';
import { humanize } from '@/lib/format';
import { cn } from '@/lib/utils';

const TONES = {
    success: 'border-success/30 bg-success/10 text-success',
    warning: 'border-warning/30 bg-warning/10 text-warning',
    danger: 'border-danger/30 bg-danger/10 text-danger',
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
