export const APP_ROUTES = {
    home: '/',
    dashboard: '/dashboard',
    admin: '/admin',
    'tickets.index': '/tickets',
    'ai.index': '/ai',
    'referrals.index': '/referrals',
    // make:module adds new modules above this line.
    'developer.tokens': '/developer/tokens',
    'developer.webhooks': '/developer/webhooks',
    'security.account': '/security/account',
    'security.mfa': '/security/mfa',
    'account.profile': '/account/profile',
    login: '/login',
    'login.otp': '/login/otp',
    'login.demo': '/login/demo',
    register: '/register',
    'password.request': '/forgot-password',
    'sudo.confirm': '/sudo',
    'faq.index': '/faq',
    'api.docs.ui': '/docs/api',
} as const;

export type AppRouteName = keyof typeof APP_ROUTES;

/** Resolve a named application route via Ziggy when mounted, falling back to the typed route table. */
export function appRoute(name: AppRouteName): string {
    if (typeof route === 'function') {
        try {
            return String(route(name));
        } catch {
            return APP_ROUTES[name];
        }
    }

    return APP_ROUTES[name];
}

export const API_ENDPOINTS = {
    ticketsSummary: '/api/v1/tickets?per_page=4',
    aiRunsSummary: '/api/v1/ai/runs?per_page=4',
    tokens: '/api/v1/me/tokens',
    webhooks: '/api/v1/webhooks',
} as const;
