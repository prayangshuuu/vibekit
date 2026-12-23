import { Button } from '@/components/ui/button';
import { type PageMeta } from '@/lib/api';

/** Page one keeps the bare path, so it matches the documented endpoint. */
export function pagedPath(path: string, page: number): string {
    return page > 1 ? `${path}?page=${page}` : path;
}

export function Pagination({ meta, label, onChange }: { meta: PageMeta | null; label: string; onChange: (page: number) => void }) {
    if (!meta || meta.total <= meta.per_page) {
        return null;
    }

    const pages = Math.ceil(meta.total / meta.per_page);

    return (
        <nav aria-label={`${label} pages`} className="flex items-center justify-between gap-3 text-sm">
            <Button type="button" size="sm" variant="outline" disabled={meta.current_page <= 1} onClick={() => onChange(meta.current_page - 1)}>
                Previous
            </Button>
            <span className="text-muted-foreground text-xs">
                Page {meta.current_page} of {pages}
            </span>
            <Button type="button" size="sm" variant="outline" disabled={meta.current_page >= pages} onClick={() => onChange(meta.current_page + 1)}>
                Next
            </Button>
        </nav>
    );
}
