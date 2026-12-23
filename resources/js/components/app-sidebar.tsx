import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/react';
import { BookOpen, Gift, HelpCircle, KeyRound, LayoutGrid, LifeBuoy, Shield, Sparkles, Webhook } from 'lucide-react';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        url: '/dashboard',
        icon: LayoutGrid,
    },
    {
        title: 'Support Tickets',
        url: '/tickets',
        icon: LifeBuoy,
    },
    {
        title: 'AI Runs',
        url: '/ai',
        icon: Sparkles,
    },
    {
        title: 'Referrals',
        url: '/referrals',
        icon: Gift,
    },
    {
        title: 'API Tokens',
        url: '/developer/tokens',
        icon: KeyRound,
    },
    {
        title: 'Webhooks',
        url: '/developer/webhooks',
        icon: Webhook,
    },
    {
        title: 'Sessions & Privacy',
        url: '/security/account',
        icon: Shield,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'FAQ',
        url: '/faq',
        icon: HelpCircle,
    },
    {
        title: 'API Docs',
        url: '/docs/api',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
