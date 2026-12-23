import { LucideIcon } from 'lucide-react';
import { type components } from './api';

/** Response shapes of the v1 API, generated from its OpenAPI contract with `npm run api:types`. */
export type ApiSchemas = components['schemas'];

export interface Auth {
    user: User | null;
    real_user_id?: number | null;
}

export interface ImpersonationState {
    active: boolean;
    target_name?: string | null;
    target_email?: string | null;
    expires_at: string;
}

export interface Branding {
    name: string;
    tagline: string;
    theme: {
        primary_color: string;
        accent_color: string;
    };
    logos: {
        light_url: string;
        dark_url: string;
    };
    favicon_url: string;
    announcement: {
        message: string;
        level?: 'info' | 'warning';
    } | null;
}

export interface FlashMessages {
    success?: string | null;
    error?: string | null;
    info?: string | null;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** Hidden while this module is off. */
    module?: Module;
}

export type Module = 'tickets' | 'referrals' | 'ai' | 'registrations';

export interface SharedData {
    name: string;
    branding: Branding;
    /** Which modules an admin has switched on. */
    modules?: Record<Module, boolean>;
    auth: Auth;
    impersonation: ImpersonationState | null;
    flash?: FlashMessages;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    role?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
}
