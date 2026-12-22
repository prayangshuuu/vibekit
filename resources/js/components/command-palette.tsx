import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { useAppearance } from '@/hooks/use-appearance';
import { router } from '@inertiajs/react';
import { BookOpen, Home, Laptop, Moon, Search, Sun } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

interface CommandAction {
    id: string;
    label: string;
    group: string;
    icon: typeof Home;
    perform: () => void;
}

interface CommandPaletteProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

export function CommandPalette({ open, onOpenChange }: CommandPaletteProps) {
    const [query, setQuery] = useState('');
    const { updateAppearance } = useAppearance();

    useEffect(() => {
        const handleKeyDown = (event: KeyboardEvent) => {
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                onOpenChange(!open);
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [open, onOpenChange]);

    const actions = useMemo<CommandAction[]>(
        () => [
            {
                id: 'home',
                label: 'Go to Home',
                group: 'Navigation',
                icon: Home,
                perform: () => {
                    onOpenChange(false);
                    router.visit('/');
                },
            },
            {
                id: 'api-docs',
                label: 'Open API Documentation',
                group: 'Navigation',
                icon: BookOpen,
                perform: () => {
                    onOpenChange(false);
                    window.location.assign('/docs/api');
                },
            },
            {
                id: 'theme-light',
                label: 'Switch theme to Light',
                group: 'Appearance',
                icon: Sun,
                perform: () => {
                    updateAppearance('light');
                    onOpenChange(false);
                },
            },
            {
                id: 'theme-dark',
                label: 'Switch theme to Dark',
                group: 'Appearance',
                icon: Moon,
                perform: () => {
                    updateAppearance('dark');
                    onOpenChange(false);
                },
            },
            {
                id: 'theme-system',
                label: 'Switch theme to System',
                group: 'Appearance',
                icon: Laptop,
                perform: () => {
                    updateAppearance('system');
                    onOpenChange(false);
                },
            },
        ],
        [onOpenChange, updateAppearance],
    );

    const filtered = useMemo(() => {
        const normalized = query.trim().toLowerCase();
        if (!normalized) {
            return actions;
        }

        return actions.filter((action) => action.label.toLowerCase().includes(normalized) || action.group.toLowerCase().includes(normalized));
    }, [actions, query]);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-lg">
                <DialogTitle className="sr-only">Command palette</DialogTitle>
                <DialogDescription className="sr-only">Search navigation destinations and theme preferences.</DialogDescription>
                <div className="border-border flex items-center border-b px-3">
                    <Search className="text-muted-foreground mr-2 h-4 w-4 shrink-0" />
                    <input
                        type="text"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder="Type a command or search..."
                        aria-label="Search commands"
                        autoFocus
                        className="text-foreground placeholder:text-muted-foreground h-11 w-full bg-transparent text-sm outline-none"
                    />
                </div>
                <div className="max-h-72 overflow-y-auto p-2" role="listbox" aria-label="Available commands">
                    {filtered.length === 0 ? (
                        <p className="text-muted-foreground px-3 py-6 text-center text-sm">No matching commands.</p>
                    ) : (
                        filtered.map((action) => {
                            const Icon = action.icon;

                            return (
                                <button
                                    key={action.id}
                                    type="button"
                                    role="option"
                                    onClick={action.perform}
                                    className="text-foreground hover:bg-muted focus:bg-muted flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-none"
                                >
                                    <span className="flex items-center gap-2.5">
                                        <Icon className="text-muted-foreground h-4 w-4" />
                                        <span>{action.label}</span>
                                    </span>
                                    <span className="text-muted-foreground text-xs">{action.group}</span>
                                </button>
                            );
                        })
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
