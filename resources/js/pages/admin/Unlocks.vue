<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { LockOpen } from '@lucide/vue';
import PersonCell from '@/components/admin/PersonCell.vue';
import { formatDateTime } from '@/components/discovery/format';
import PaginationLinks from '@/components/discovery/PaginationLinks.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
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
import { index as unlocksIndex } from '@/routes/admin/unlocks';
import type { AdminUnlock } from '@/types/admin';
import type { Paginated } from '@/types/discovery';

type Props = {
    unlocks: Paginated<AdminUnlock>;
};

defineProps<Props>();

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
                        title: 'Unlocks',
                        href: unlocksIndex(),
                    },
                ],
            },
        ],
        AdminLayout,
    ],
});
</script>

<template>
    <div class="flex flex-col gap-6">
        <Head title="Unlocks · Admin" />

        <PageHeader
            title="Unlocks"
            description="Profiles members have paid to unlock, newest first. To revoke an unlock, refund its payment."
        />

        <template v-if="unlocks.data.length > 0">
            <div class="rounded-xl border">
                <Table>
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="px-4">Unlocked</TableHead>
                            <TableHead>Buyer</TableHead>
                            <TableHead>Unlocked profile</TableHead>
                            <TableHead class="text-right">Amount</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead class="px-4">Payment</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="unlock in unlocks.data"
                            :key="unlock.id"
                        >
                            <TableCell class="px-4 align-top">
                                <div>
                                    {{ formatDateTime(unlock.created_at) }}
                                </div>
                                <div
                                    v-if="unlock.revoked_at"
                                    class="text-xs text-muted-foreground"
                                >
                                    Revoked
                                    {{ formatDateTime(unlock.revoked_at) }}
                                </div>
                            </TableCell>
                            <TableCell class="max-w-56 align-top">
                                <PersonCell :person="unlock.buyer" />
                            </TableCell>
                            <TableCell class="max-w-48 align-top">
                                <PersonCell :person="unlock.target" />
                            </TableCell>
                            <TableCell
                                class="text-right align-top font-medium tabular-nums"
                            >
                                {{ unlock.amount }}
                            </TableCell>
                            <TableCell class="align-top">
                                <StatusBadge :status="unlock.status" />
                            </TableCell>
                            <TableCell
                                class="max-w-40 px-4 align-top font-mono text-xs text-muted-foreground"
                            >
                                <span
                                    v-if="unlock.payment_id"
                                    class="block truncate"
                                    :title="unlock.payment_id"
                                >
                                    {{ unlock.payment_id }}
                                </span>
                                <span v-else>—</span>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <PaginationLinks :paginator="unlocks" noun="unlocks" />
        </template>

        <EmptyState
            v-else
            title="No unlocks yet"
            description="Unlocks appear here once a member's payment for a profile has been confirmed."
        >
            <template #icon><LockOpen /></template>
        </EmptyState>
    </div>
</template>
