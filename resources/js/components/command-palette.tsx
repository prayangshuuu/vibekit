import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { type Appearance, useAppearance } from '@/hooks/use-appearance';
import { footerNavItems, isExternalPage, paletteNavItems } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Home, Laptop, type LucideIcon, Moon, Search, Sun } from 'lucide-react';
import { type KeyboardEvent as ReactKeyboardEvent, useEffect, useMemo, useState } from 'react';

interface CommandAction {
    id: string;
    label: string;
    group: string;
    icon: LucideIcon;
    perform: () => void;
}

interface CommandPaletteProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

const THEMES: { mode: Appearance; label: string; icon: LucideIcon }[] = [
    { mode: 'light', label: 'Use light theme', icon: Sun },
    { mode: 'dark', label: 'Use dark theme', icon: Moon },
    { mode: 'system', label: 'Match system theme', icon: Laptop },
];

function go(url: string) {
    if (isExternalPage(url)) {
        window.location.assign(url);
    } else {
        router.visit(url);
    }
}

export function CommandPalette({ open, onOpenChange }: CommandPaletteProps) {
    const { auth, modules } = usePage<SharedData>().props;
    const [query, setQuery] = useState('');
    const [activeIndex, setActiveIndex] = useState(0);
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

    useEffect(() => {
        if (open) {
            setQuery('');
            setActiveIndex(0);
        }
    }, [open]);

    const actions = useMemo<CommandAction[]>(
        () => [
            ...[
                { title: 'Home', url: '/', icon: Home },
                ...paletteNavItems(auth?.user, (module) => modules?.[module] ?? true),
                ...footerNavItems,
            ].map((item) => ({
                id: item.url,
                label: item.title,
                group: 'Go to',
                icon: item.icon ?? Home,
                perform: () => go(item.url),
            })),
            ...THEMES.map(({ mode, label, icon }) => ({
                id: `theme-${mode}`,
                label,
                group: 'Appearance',
                icon,
                perform: () => updateAppearance(mode),
            })),
        ],
        [auth?.user, updateAppearance, modules],
    );

    const filtered = useMemo(() => {
        const normalized = query.trim().toLowerCase();
        return normalized ? actions.filter((action) => `${action.label} ${action.group}`.toLowerCase().includes(normalized)) : actions;
    }, [actions, query]);

    const active = filtered[activeIndex];

    useEffect(() => {
        if (active) {
            document.getElementById(`command-${active.id}`)?.scrollIntoView?.({ block: 'nearest' });
        }
    }, [active]);

    function select(action: CommandAction) {
        onOpenChange(false);
        action.perform();
    }

    function handleKeys(event: ReactKeyboardEvent) {
        if (filtered.length === 0) {
            return;
        }
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            setActiveIndex((index) => (index + step + filtered.length) % filtered.length);
        } else if (event.key === 'Enter' && active) {
            event.preventDefault();
            select(active);
        }
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-lg">
                <DialogTitle className="sr-only">Command palette</DialogTitle>
                <DialogDescription className="sr-only">Search pages and theme settings. Use the arrow keys and Enter to choose.</DialogDescription>
                <div className="border-border flex items-center border-b pr-10 pl-3">
                    <Search className="text-muted-foreground mr-2 h-4 w-4 shrink-0" aria-hidden />
                    <input
                        type="text"
                        role="combobox"
                        aria-expanded
                        aria-controls="command-list"
                        aria-activedescendant={active ? `command-${active.id}` : undefined}
                        aria-label="Search commands"
                        value={query}
                        onChange={(e) => {
                            setQuery(e.target.value);
                            setActiveIndex(0);
                        }}
                        onKeyDown={handleKeys}
                        placeholder="Search pages and settings..."
                        autoFocus
                        className="text-foreground placeholder:text-muted-foreground h-11 w-full bg-transparent text-sm outline-none"
                    />
                </div>
                <div id="command-list" className="max-h-72 overflow-y-auto p-2" role="listbox" aria-label="Available commands">
                    {filtered.length === 0 ? (
                        <p className="text-muted-foreground px-3 py-6 text-center text-sm">No matching commands.</p>
                    ) : (
                        filtered.map((action, index) => {
                            const Icon = action.icon;

                            return (
                                <button
                                    key={action.id}
                                    id={`command-${action.id}`}
                                    type="button"
                                    role="option"
                                    tabIndex={-1}
                                    aria-selected={index === activeIndex}
                                    onMouseMove={() => setActiveIndex(index)}
                                    onClick={() => select(action)}
                                    className={cn(
                                        'text-foreground flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm',
                                        index === activeIndex && 'bg-accent',
                                    )}
                                >
                                    <span className="flex items-center gap-2.5">
                                        <Icon className="text-muted-foreground h-4 w-4" aria-hidden />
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
