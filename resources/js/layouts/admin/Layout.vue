<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Activity,
    Cpu,
    CreditCard,
    ExternalLink,
    Flag,
    LayoutDashboard,
    LockOpen,
    Settings,
    Users,
} from '@lucide/vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { dashboard as adminDashboard } from '@/routes/admin';
import { index as paymentsIndex } from '@/routes/admin/payments';
import { index as processingIndex } from '@/routes/admin/processing';
import { index as reportsIndex } from '@/routes/admin/reports';
import { edit as editSettings } from '@/routes/admin/settings';
import { index as unlocksIndex } from '@/routes/admin/unlocks';
import { index as usersIndex } from '@/routes/admin/users';
import type { NavItem } from '@/types';

const navItems: NavItem[] = [
    { title: 'Overview', href: adminDashboard(), icon: LayoutDashboard },
    { title: 'Users', href: usersIndex(), icon: Users },
    { title: 'Reports', href: reportsIndex(), icon: Flag },
    { title: 'Payments', href: paymentsIndex(), icon: CreditCard },
    { title: 'Unlocks', href: unlocksIndex(), icon: LockOpen },
    { title: 'AI processing', href: processingIndex(), icon: Cpu },
    { title: 'Settings', href: editSettings(), icon: Settings },
];

// Horizon serves its own dashboard outside the Inertia app.
const QUEUE_MONITOR_URL = '/horizon';

const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

function isActive(item: NavItem, index: number): boolean {
    // "Overview" is the prefix of every other admin URL, so match it exactly.
    return index === 0
        ? isCurrentUrl(item.href)
        : isCurrentOrParentUrl(item.href);
}

const linkClass =
    'inline-flex items-center gap-2 rounded-md px-3 py-2 text-sm font-medium whitespace-nowrap text-muted-foreground outline-none transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-[current=page]:bg-accent aria-[current=page]:text-foreground';
</script>

<template>
    <div class="flex h-full min-w-0 flex-1 flex-col">
        <div class="border-b border-sidebar-border/70 px-4 pt-4 md:px-6">
            <p
                class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
            >
                Administration
            </p>
            <nav
                class="-mx-4 mt-2 overflow-x-auto px-4 pb-3 md:-mx-6 md:px-6"
                aria-label="Administration"
            >
                <ul class="flex w-max items-center gap-1">
                    <li
                        v-for="(item, index) in navItems"
                        :key="toUrl(item.href)"
                    >
                        <Link
                            :href="item.href"
                            :aria-current="
                                isActive(item, index) ? 'page' : undefined
                            "
                            :class="linkClass"
                        >
                            <component
                                :is="item.icon"
                                class="size-4"
                                aria-hidden="true"
                            />
                            {{ item.title }}
                        </Link>
                    </li>
                    <li class="ml-1 border-l border-sidebar-border/70 pl-2">
                        <a
                            :href="QUEUE_MONITOR_URL"
                            target="_blank"
                            rel="noopener noreferrer"
                            :class="linkClass"
                        >
                            <Activity class="size-4" aria-hidden="true" />
                            Queue monitor
                            <ExternalLink class="size-3.5" aria-hidden="true" />
                            <span class="sr-only">(opens in a new tab)</span>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>

        <div class="flex min-w-0 flex-1 flex-col gap-6 p-4 md:p-6">
            <slot />
        </div>
    </div>
</template>
