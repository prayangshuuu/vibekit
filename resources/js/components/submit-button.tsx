import { Button, type ButtonProps } from '@/components/ui/button';
import { LoaderCircle } from 'lucide-react';

export function SubmitButton({ pending, disabled, children, ...props }: ButtonProps & { pending: boolean }) {
    return (
        <Button type="submit" disabled={pending || disabled} aria-busy={pending} {...props}>
            {pending && <LoaderCircle className="animate-spin" aria-hidden />}
            {children}
        </Button>
    );
}
