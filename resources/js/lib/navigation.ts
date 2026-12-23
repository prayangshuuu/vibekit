import { type NavItem, type User } from '@/types';
import { BookOpen, Gift, HelpCircle, KeyRound, LayoutGrid, LifeBuoy, LockKeyhole, Shield, Sparkles, UserRound, Webhook } from 'lucide-react';

export const isAdmin = (user: User | null | undefined): boolean => user?.role === 'admin';

/** Admin accounts cannot open the user workspace, so their home is the admin panel. */
export const homeFor = (user: User | null | undefined): string => (isAdmin(user) ? '/admin' : '/dashboard');

const accountItems: NavItem[] = [
    { title: 'Profile', url: '/account/profile', icon: UserRound },
    { title: 'Security & MFA', url: '/security/mfa', icon: LockKeyhole },
];

const workspaceItems: NavItem[] = [
    { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid },
    { title: 'Support Tickets', url: '/tickets', icon: LifeBuoy },
    { title: 'AI Runs', url: '/ai', icon: Sparkles },
    { title: 'Referrals', url: '/referrals', icon: Gift },
    { title: 'API Tokens', url: '/developer/tokens', icon: KeyRound },
    { title: 'Webhooks', url: '/developer/webhooks', icon: Webhook },
    { title: 'Sessions & Privacy', url: '/security/account', icon: Shield },
];

const adminItems: NavItem[] = [{ title: 'Admin panel', url: '/admin', icon: LayoutGrid }];

export const mainNavItems = (admin: boolean): NavItem[] => (admin ? [...adminItems, ...accountItems] : workspaceItems);

export const paletteNavItems = (user: User | null | undefined): NavItem[] =>
    user ? (isAdmin(user) ? mainNavItems(true) : [...workspaceItems, ...accountItems]) : [];

export const footerNavItems: NavItem[] = [
    { title: 'FAQ', url: '/faq', icon: HelpCircle },
    { title: 'API Docs', url: '/docs/api', icon: BookOpen },
];

/** Served outside Inertia, so these need a full page load. */
export const isExternalPage = (url: string): boolean => url.startsWith('/admin') || url.startsWith('/docs/');
