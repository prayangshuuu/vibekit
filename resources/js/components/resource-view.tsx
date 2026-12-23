import { ErrorNotice } from '@/components/error-notice';
import { Skeleton } from '@/components/ui/skeleton';
import { type ApiResource } from '@/hooks/use-api-resource';
import { type ReactNode } from 'react';

interface ResourceViewProps<T> {
    resource: ApiResource<T>;
    empty?: string;
    children: (data: T) => ReactNode;
}

/** Renders a loaded resource. "Nothing here" only appears after a successful, empty response. */
export function ResourceView<T>({ resource, empty, children }: ResourceViewProps<T>) {
    const { data, error, loading, reload } = resource;

    if (data === null) {
        return error && !loading ? (
            <ErrorNotice error={error} onRetry={() => void reload()} />
        ) : (
            <div role="status" aria-label="Loading" className="space-y-2">
                <Skeleton className="h-12 w-full" />
                <Skeleton className="h-12 w-full" />
                <Skeleton className="h-12 w-2/3" />
            </div>
        );
    }

    return (
        <div className="space-y-3">
            <ErrorNotice error={error} onRetry={() => void reload()} />
            {empty && Array.isArray(data) && data.length === 0 ? (
                <p className="text-muted-foreground rounded-md border border-dashed p-6 text-center text-sm">{empty}</p>
            ) : (
                children(data)
            )}
        </div>
    );
}
