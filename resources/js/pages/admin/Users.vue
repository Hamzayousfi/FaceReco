<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { BadgeCheck, Search, Users, X } from '@lucide/vue';
import { ref, watch } from 'vue';
import FilterSelect from '@/components/admin/FilterSelect.vue';
import {
    countryName,
    formatDate,
    formatDateTime,
} from '@/components/discovery/format';
import PaginationLinks from '@/components/discovery/PaginationLinks.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AdminLayout from '@/layouts/admin/Layout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard as adminDashboard } from '@/routes/admin';
import { index as usersIndex, show as showUser } from '@/routes/admin/users';
import type { AdminUserFilters, AdminUserRow } from '@/types/admin';
import type { Paginated } from '@/types/discovery';

type Props = {
    users: Paginated<AdminUserRow>;
    filters: AdminUserFilters;
};

const props = defineProps<Props>();

defineOptions({
    layout: [
        [
            AppLayout,
            {
                breadcrumbs: [
                    {
                        title: 'Admin',
                        href: adminDashboard(),
                    },
                    {
                        title: 'Users',
                        href: usersIndex(),
                    },
                ],
            },
        ],
        AdminLayout,
    ],
});

const statusOptions = [
    { value: 'active', label: 'Active' },
    { value: 'suspended', label: 'Suspended' },
];

const search = ref<string | number>(props.filters.search);
const status = ref<string>(props.filters.status);

watch(
    () => props.filters,
    (filters) => {
        search.value = filters.search;
        status.value = filters.status;
    },
);

function apply(): void {
    const query: Record<string, string> = {};
    const term = String(search.value).trim();

    if (term !== '') {
        query.search = term;
    }

    if (status.value !== '') {
        query.status = status.value;
    }

    router.get(usersIndex.url(), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function clear(): void {
    search.value = '';
    status.value = '';
    apply();
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <Head title="Users · Admin" />

        <PageHeader
            title="Users"
            description="Search accounts by name, email or username. Photos and biometric data are never shown in the admin area."
        />

        <form
            class="flex flex-col gap-3 sm:flex-row sm:items-end"
            role="search"
            aria-label="Filter users"
            @submit.prevent="apply"
        >
            <div class="grid flex-1 gap-2 sm:max-w-sm">
                <Label for="user-search">Search</Label>
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="user-search"
                        v-model="search"
                        type="search"
                        maxlength="100"
                        placeholder="Name, email or username"
                        autocomplete="off"
                        class="pl-9"
                    />
                </div>
            </div>

            <!-- The select applies immediately; the search box on submit. -->
            <FilterSelect
                v-model="status"
                label="Status"
                :options="statusOptions"
                all-label="All statuses"
                @update:model-value="apply"
            />

            <div class="flex gap-2">
                <Button type="submit">Search</Button>
                <Button
                    v-if="filters.search !== '' || filters.status !== ''"
                    type="button"
                    variant="ghost"
                    @click="clear"
                >
                    <X aria-hidden="true" />
                    Clear
                </Button>
            </div>
        </form>

        <template v-if="users.data.length > 0">
            <div class="rounded-xl border">
                <Table>
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="px-4">User</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Country</TableHead>
                            <TableHead class="text-right">Photos</TableHead>
                            <TableHead class="text-right">Unlocks</TableHead>
                            <TableHead>Last active</TableHead>
                            <TableHead class="px-4">Joined</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="user in users.data" :key="user.id">
                            <TableCell class="max-w-72 px-4">
                                <div class="flex items-center gap-2">
                                    <Link
                                        :href="showUser(user.id)"
                                        class="truncate rounded-sm font-medium underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    >
                                        {{ user.name }}
                                    </Link>
                                    <Badge
                                        v-if="user.role === 'administrator'"
                                        variant="secondary"
                                    >
                                        Admin
                                    </Badge>
                                </div>
                                <div
                                    class="flex items-center gap-1 text-xs text-muted-foreground"
                                >
                                    <span class="truncate">
                                        {{ user.email }}
                                    </span>
                                    <BadgeCheck
                                        v-if="user.email_verified"
                                        class="size-3.5 shrink-0 text-emerald-600 dark:text-emerald-400"
                                        role="img"
                                        aria-label="Email verified"
                                    />
                                    <span v-else class="shrink-0">
                                        (unverified)
                                    </span>
                                </div>
                                <div
                                    v-if="user.username"
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    @{{ user.username }}
                                </div>
                            </TableCell>
                            <TableCell>
                                <StatusBadge :status="user.status" />
                            </TableCell>
                            <TableCell>
                                {{ countryName(user.country) || '—' }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ user.photos_count }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ user.unlocks_count }}
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ formatDateTime(user.last_active_at) }}
                            </TableCell>
                            <TableCell class="px-4 text-muted-foreground">
                                {{ formatDate(user.created_at) }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <PaginationLinks :paginator="users" noun="users" />
        </template>

        <EmptyState
            v-else
            title="No users found"
            description="No account matches this search. Try a different name, email or username, or clear the filters."
        >
            <template #icon><Users /></template>
            <template
                v-if="filters.search !== '' || filters.status !== ''"
                #action
            >
                <Button variant="outline" @click="clear">Clear filters</Button>
            </template>
        </EmptyState>
    </div>
</template>
