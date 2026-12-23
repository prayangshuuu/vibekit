import { isExternalPage } from '@/lib/navigation';
import { toast } from '@/lib/toast';

const MESSAGES: Record<number, string> = {
    403: 'You do not have permission to do that.',
    419: 'Your session has expired. Reload the page and try again.',
    429: 'Too many attempts. Wait a minute and try again.',
    503: 'The app is down for maintenance. Try again shortly.',
};

/**
 * Handles visits that end on something other than an Inertia page, which Inertia would show as raw
 * HTML in a popup. Returns false to keep that popup, which is useful for debugging server errors.
 */
export function handleInvalidResponse(status: number, path: string, assign: (url: string) => void): boolean {
    // Admins are redirected here after signing in, but both refuse them until two-factor is set up.
    if (status === 403 && (path === '/admin' || path === '/dashboard')) {
        assign('/security/mfa');
        return true;
    }

    if (status < 400 && isExternalPage(path)) {
        assign(path);
        return true;
    }

    const message = MESSAGES[status];
    if (message) {
        toast(message, 'error');
        return true;
    }

    return false;
}
