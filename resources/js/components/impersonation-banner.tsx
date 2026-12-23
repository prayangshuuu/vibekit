import { Button } from '@/components/ui/button';
import { type SharedData } from '@/types';
import { useForm, usePage } from '@inertiajs/react';

export function ImpersonationBanner() {
    const { impersonation } = usePage<SharedData>().props;
    const { post, processing } = useForm({});

    if (!impersonation?.active) {
        return null;
    }

    return (
        <div role="status" className="bg-background border-warning/30 sticky top-0 z-50 border-b text-sm">
            <div className="bg-warning/10 text-warning flex items-center justify-between gap-3 px-4 py-2">
                <span>
                    Read-only impersonation: viewing as <strong>{impersonation.target_name}</strong> ({impersonation.target_email})
                </span>
                <Button type="button" size="sm" variant="outline" disabled={processing} onClick={() => post('/impersonation/exit')}>
                    Exit impersonation
                </Button>
            </div>
        </div>
    );
}
