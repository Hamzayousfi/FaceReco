import { usePage } from '@inertiajs/vue3';
import {
    Images,
    LayoutGrid,
    LockOpen,
    MessageCircle,
    ShieldCheck,
    Users,
} from '@lucide/vue';
import type { ComputedRef } from 'vue';
import { computed } from 'vue';
import { dashboard } from '@/routes';
import { dashboard as adminDashboard } from '@/routes/admin';
import { index as matchesIndex } from '@/routes/matches';
import { index as messagesIndex } from '@/routes/messages';
import { index as photosIndex } from '@/routes/photos';
import { index as unlocksIndex } from '@/routes/unlocks';
import type { NavItem } from '@/types';

export type UseMainNavigationReturn = {
    mainNavItems: ComputedRef<NavItem[]>;
    adminNavItems: ComputedRef<NavItem[]>;
    unreadMessages: ComputedRef<number>;
};

/**
 * The member navigation shared by the sidebar and the header layout.
 */
export function useMainNavigation(): UseMainNavigationReturn {
    const page = usePage();

    const unreadMessages = computed(() => {
        const count = Number(page.props.unreadMessages ?? 0);

        return Number.isFinite(count) && count > 0 ? count : 0;
    });

    const mainNavItems = computed<NavItem[]>(() => [
        {
            title: 'Dashboard',
            href: dashboard(),
            icon: LayoutGrid,
        },
        {
            title: 'Matches',
            href: matchesIndex(),
            icon: Users,
            matchChildren: true,
        },
        {
            title: 'Unlocked',
            href: unlocksIndex(),
            icon: LockOpen,
            matchChildren: true,
        },
        {
            title: 'Messages',
            href: messagesIndex(),
            icon: MessageCircle,
            matchChildren: true,
            badge: unreadMessages.value,
            badgeLabel:
                unreadMessages.value === 1
                    ? '1 unread message'
                    : `${unreadMessages.value} unread messages`,
        },
        {
            title: 'My photos',
            href: photosIndex(),
            icon: Images,
            matchChildren: true,
        },
    ]);

    const adminNavItems = computed<NavItem[]>(() =>
        page.props.auth.user?.is_admin
            ? [
                  {
                      title: 'Admin',
                      href: adminDashboard(),
                      icon: ShieldCheck,
                      matchChildren: true,
                  },
              ]
            : [],
    );

    return { mainNavItems, adminNavItems, unreadMessages };
}

export function formatBadgeCount(count: number): string {
    return count > 99 ? '99+' : String(count);
}
