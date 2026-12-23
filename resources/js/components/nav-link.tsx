import { isExternalPage } from '@/lib/navigation';
import { type InertiaLinkProps, Link } from '@inertiajs/react';
import { type AnchorHTMLAttributes, forwardRef } from 'react';

type NavLinkProps = AnchorHTMLAttributes<HTMLAnchorElement> & { href: string };

/** Uses an Inertia visit where possible and a normal link for pages outside the React app. */
export const NavLink = forwardRef<HTMLAnchorElement, NavLinkProps>(({ href, ...props }, ref) =>
    isExternalPage(href) ? (
        <a ref={ref} href={href} {...props} />
    ) : (
        <Link ref={ref} href={href} prefetch {...(props as Omit<InertiaLinkProps, 'href'>)} />
    ),
);
NavLink.displayName = 'NavLink';
