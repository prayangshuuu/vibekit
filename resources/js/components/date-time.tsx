import { formatDateTime } from '@/lib/format';

export function DateTime({ value, fallback = 'Never' }: { value: string | null; fallback?: string }) {
    return value ? <time dateTime={value}>{formatDateTime(value)}</time> : <>{fallback}</>;
}
