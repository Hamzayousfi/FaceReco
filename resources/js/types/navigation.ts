import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
    /** Count shown next to the item (e.g. unread messages). Hidden when 0. */
    badge?: number;
    /** Screen-reader text for the badge, e.g. "3 unread messages". */
    badgeLabel?: string;
    /** Also mark the item active on child URLs (e.g. /matches/123). */
    matchChildren?: boolean;
};
