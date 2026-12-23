import { appRoute } from '@/lib/routes';
import { type Module, type NavItem, type User } from '@/types';
import { BookOpen, Gift, HelpCircle, KeyRound, LayoutGrid, LifeBuoy, LockKeyhole, Shield, Sparkles, Webhook } from 'lucide-react';

export const isAdmin = (user: User | null | undefined): boolean => user?.role === 'admin';

/** Admin accounts cannot open the user workspace, so their home is the admin panel. */
export const homeFor = (user: User | null | undefined): string => appRoute(isAdmin(user) ? 'admin' : 'dashboard');

const accountItems: NavItem[] = [{ title: 'Security & MFA', url: appRoute('security.mfa'), icon: LockKeyhole }];

const workspaceItems: NavItem[] = [
    { title: 'Dashboard', url: appRoute('dashboard'), icon: LayoutGrid },
    { title: 'Support Tickets', url: appRoute('tickets.index'), icon: LifeBuoy, module: 'tickets' },
    { title: 'AI Runs', url: appRoute('ai.index'), icon: Sparkles, module: 'ai' },
    { title: 'Referrals', url: appRoute('referrals.index'), icon: Gift, module: 'referrals' },
    // make:module adds new modules above this line.
    { title: 'API Tokens', url: appRoute('developer.tokens'), icon: KeyRound },
    { title: 'Webhooks', url: appRoute('developer.webhooks'), icon: Webhook },
    { title: 'Sessions & Privacy', url: appRoute('security.account'), icon: Shield },
];

const adminItems: NavItem[] = [{ title: 'Admin panel', url: appRoute('admin'), icon: LayoutGrid }];

type IsOn = (module: Module) => boolean;

export const mainNavItems = (admin: boolean, isOn: IsOn): NavItem[] =>
    admin ? [...adminItems, ...accountItems] : workspaceItems.filter((item) => !item.module || isOn(item.module));

export const paletteNavItems = (user: User | null | undefined, isOn: IsOn): NavItem[] =>
    user ? [...mainNavItems(isAdmin(user), isOn), ...(isAdmin(user) ? [] : accountItems)] : [];

export const footerNavItems: NavItem[] = [
    { title: 'FAQ', url: appRoute('faq.index'), icon: HelpCircle },
    { title: 'API Docs', url: appRoute('api.docs.ui'), icon: BookOpen },
];

/** Served outside Inertia, so these need a full page load. */
export const isExternalPage = (url: string): boolean => url.startsWith('/admin') || url.startsWith('/docs/');
