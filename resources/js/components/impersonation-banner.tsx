import { Button } from '@/components/ui/button';
import { useForm, usePage } from '@inertiajs/react';

interface ImpersonationProps {
    impersonation?: {
        active: boolean;
        target_name: string;
        target_email: string;
        expires_at: string;
    } | null;
}

export function ImpersonationBanner() {
    const { impersonation } = usePage().props as unknown as ImpersonationProps;
    const { post, processing } = useForm({});

    if (!impersonation?.active) {
        return null;
    }

    return (
        <div
            role="status"
            className="sticky top-0 z-50 flex items-center justify-between border-b border-amber-300 bg-amber-100 px-4 py-2 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
        >
            <span>
                Read-only impersonation: viewing as <strong>{impersonation.target_name}</strong> ({impersonation.target_email})
            </span>
            <Button type="button" size="sm" variant="outline" disabled={processing} onClick={() => post('/impersonation/exit')}>
                Exit impersonation
            </Button>
        </div>
    );
}
