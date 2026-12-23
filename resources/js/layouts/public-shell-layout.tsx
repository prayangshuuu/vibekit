import { CommandPalette } from '@/components/command-palette';
import { ToastProvider } from '@/components/toaster';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Menu, Moon, Search, Sun, X } from 'lucide-react';
import { ReactNode, useState } from 'react';

interface PublicShellLayoutProps {
    children: ReactNode;
}

export default function PublicShellLayout({ children }: PublicShellLayoutProps) {
    const { branding } = usePage<SharedData>().props;
    const { isDark, updateAppearance } = useAppearance();
    const [paletteOpen, setPaletteOpen] = useState(false);
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

    const toggleTheme = () => {
        updateAppearance(isDark ? 'light' : 'dark');
    };

    return (
        <ToastProvider>
            <div className="bg-background text-foreground flex min-h-screen flex-col">
                {branding?.announcement && (
                    <div
                        role="region"
                        aria-label="Announcement"
                        className="border-border bg-muted/60 border-b px-4 py-2 text-center text-xs font-medium"
                    >
                        {branding.announcement.message}
                    </div>
                )}

                <header className="border-border bg-background/95 sticky top-0 z-40 border-b backdrop-blur">
                    <div className="mx-auto flex h-14 max-w-6xl items-center justify-between px-4 sm:px-6">
                        <div className="flex items-center gap-6">
                            <Link href="/" className="flex items-center gap-2 font-semibold tracking-tight">
                                <span>{branding?.name ?? 'vibekit'}</span>
                            </Link>
                            <nav className="text-muted-foreground hidden items-center gap-4 text-sm md:flex">
                                <Link href="/" className="hover:text-foreground transition-colors">
                                    Home
                                </Link>
                                <Link href="/faq" className="hover:text-foreground transition-colors">
                                    FAQ
                                </Link>
                                <a href="/docs/api" className="hover:text-foreground transition-colors">
                                    API Docs
                                </a>
                            </nav>
                        </div>

                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setPaletteOpen(true)}
                                aria-label="Open command palette"
                                className="text-muted-foreground hidden gap-2 sm:inline-flex"
                            >
                                <Search className="h-3.5 w-3.5" />
                                <span className="text-xs">Search</span>
                                <kbd className="border-border bg-muted rounded border px-1.5 py-0.5 text-[10px] font-medium">⌘K</kbd>
                            </Button>

                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                onClick={toggleTheme}
                                aria-label={isDark ? 'Switch to light theme' : 'Switch to dark theme'}
                            >
                                {isDark ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
                            </Button>

                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="md:hidden"
                                onClick={() => setMobileMenuOpen((prev) => !prev)}
                                aria-label="Toggle navigation menu"
                                aria-expanded={mobileMenuOpen}
                            >
                                {mobileMenuOpen ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
                            </Button>
                        </div>
                    </div>

                    {mobileMenuOpen && (
                        <nav className="border-border bg-background border-t px-4 py-3 md:hidden" aria-label="Mobile">
                            <div className="flex flex-col gap-2 text-sm">
                                <Link href="/" onClick={() => setMobileMenuOpen(false)} className="hover:bg-muted rounded-md px-2 py-1.5">
                                    Home
                                </Link>
                                <Link href="/faq" onClick={() => setMobileMenuOpen(false)} className="hover:bg-muted rounded-md px-2 py-1.5">
                                    FAQ
                                </Link>
                                <a href="/docs/api" onClick={() => setMobileMenuOpen(false)} className="hover:bg-muted rounded-md px-2 py-1.5">
                                    API Docs
                                </a>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setMobileMenuOpen(false);
                                        setPaletteOpen(true);
                                    }}
                                    className="hover:bg-muted rounded-md px-2 py-1.5 text-left"
                                >
                                    Command Palette (⌘K)
                                </button>
                            </div>
                        </nav>
                    )}
                </header>

                <main className="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6">{children}</main>

                <footer className="border-border text-muted-foreground border-t py-4 text-center text-xs">
                    {branding?.name ?? 'vibekit'} · {branding?.tagline ?? 'Laravel 12 starter'}
                </footer>
            </div>

            <CommandPalette open={paletteOpen} onOpenChange={setPaletteOpen} />
        </ToastProvider>
    );
}
