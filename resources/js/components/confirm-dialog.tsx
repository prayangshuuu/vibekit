import { Button, type ButtonProps } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useState } from 'react';

interface ConfirmDialogProps {
    trigger: string;
    triggerLabel?: string;
    triggerVariant?: ButtonProps['variant'];
    size?: ButtonProps['size'];
    title: string;
    description: string;
    confirmLabel: string;
    destructive?: boolean;
    pending?: boolean;
    disabled?: boolean;
    onConfirm: () => void;
}

export function ConfirmDialog({
    trigger,
    triggerLabel,
    triggerVariant = 'outline',
    size = 'sm',
    title,
    description,
    confirmLabel,
    destructive = true,
    pending = false,
    disabled = false,
    onConfirm,
}: ConfirmDialogProps) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button type="button" size={size} variant={triggerVariant} disabled={pending || disabled} aria-label={triggerLabel}>
                    {pending ? 'Working…' : trigger}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <DialogFooter className="gap-2 sm:gap-0">
                    <DialogClose asChild>
                        <Button type="button" variant="outline">
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant={destructive ? 'destructive' : 'default'}
                        onClick={() => {
                            // Close first: the action may open the identity dialog.
                            setOpen(false);
                            onConfirm();
                        }}
                    >
                        {confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
