import { CommandPalette } from '@/components/command-palette';
import { ImpersonationBanner } from '@/components/impersonation-banner';
import { SudoDialog } from '@/components/sudo-dialog';
import { ToastProvider } from '@/components/toaster';
import { SidebarProvider } from '@/components/ui/sidebar';
import { useState } from 'react';

interface AppShellProps {
    children: React.ReactNode;
    variant?: 'header' | 'sidebar';
}

export function AppShell({ children, variant = 'header' }: AppShellProps) {
    const [isOpen, setIsOpen] = useState(() => (typeof window !== 'undefined' ? localStorage.getItem('sidebar') !== 'false' : true));
    const [paletteOpen, setPaletteOpen] = useState(false);

    const handleSidebarChange = (open: boolean) => {
        setIsOpen(open);

        if (typeof window !== 'undefined') {
            localStorage.setItem('sidebar', String(open));
        }
    };

    if (variant === 'header') {
        return (
            <ToastProvider>
                <div className="flex min-h-screen w-full flex-col">
                    <ImpersonationBanner />
                    <CommandPalette open={paletteOpen} onOpenChange={setPaletteOpen} />
                    <SudoDialog />
                    {children}
                </div>
            </ToastProvider>
        );
    }

    return (
        <ToastProvider>
            <SidebarProvider defaultOpen={isOpen} open={isOpen} onOpenChange={handleSidebarChange}>
                <div className="flex min-h-screen w-full flex-col">
                    <ImpersonationBanner />
                    <CommandPalette open={paletteOpen} onOpenChange={setPaletteOpen} />
                    <SudoDialog />
                    <div className="flex flex-1">{children}</div>
                </div>
            </SidebarProvider>
        </ToastProvider>
    );
}
