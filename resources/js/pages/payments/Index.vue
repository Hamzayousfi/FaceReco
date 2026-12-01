<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ReceiptText } from '@lucide/vue';
import { formatDateTime, humanize } from '@/components/discovery/format';
import PaginationLinks from '@/components/discovery/PaginationLinks.vue';
import Heading from '@/components/Heading.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { index as matchesIndex } from '@/routes/matches';
import {
    index as paymentsIndex,
    returnMethod as paymentResult,
} from '@/routes/payments';
import type { Paginated, PaymentSummary } from '@/types/discovery';

type Props = {
    payments: Paginated<PaymentSummary>;
};

defineProps<Props>();

// Listed under "Payments" in the settings navigation.
defineOptions({
    layout: [
        [
            AppLayout,
            {
                breadcrumbs: [
                    {
                        title: 'Payments',
                        href: paymentsIndex(),
                    },
                ],
            },
        ],
        SettingsLayout,
    ],
});
</script>

<template>
    <div class="flex flex-col space-y-6">
        <Head title="Payments" />

        <h1 class="sr-only">Payments</h1>

        <Heading
            variant="small"
            title="Payments"
            description="Every payment you've made to unlock a profile"
        />

        <template v-if="payments.data.length > 0">
            <div class="rounded-xl border">
                <Table>
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="px-4">Date</TableHead>
                            <TableHead class="text-right">Amount</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Provider</TableHead>
                            <TableHead class="px-4 text-right">
                                <span class="sr-only">Details</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="payment in payments.data"
                            :key="payment.id"
                        >
                            <TableCell class="px-4">
                                <time
                                    v-if="payment.created_at"
                                    :datetime="payment.created_at"
                                >
                                    {{ formatDateTime(payment.created_at) }}
                                </time>
                                <span v-else>—</span>
                            </TableCell>
                            <TableCell
                                class="text-right font-medium tabular-nums"
                            >
                                {{ payment.amount }}
                            </TableCell>
                            <TableCell>
                                <StatusBadge :status="payment.status" />
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ humanize(payment.provider) }}
                            </TableCell>
                            <TableCell class="px-4 text-right">
                                <Button as-child variant="ghost" size="sm">
                                    <Link :href="paymentResult(payment.id)">
                                        View
                                        <span class="sr-only">
                                            payment of {{ payment.amount }}
                                            from
                                            {{
                                                formatDateTime(
                                                    payment.created_at,
                                                )
                                            }}
                                        </span>
                                    </Link>
                                </Button>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <PaginationLinks :paginator="payments" noun="payments" />
        </template>

        <EmptyState
            v-else
            title="No payments yet"
            description="When you unlock a profile, the payment and its status appear here."
        >
            <template #icon><ReceiptText /></template>
            <template #action>
                <Button as-child variant="outline">
                    <Link :href="matchesIndex()">Browse your matches</Link>
                </Button>
            </template>
        </EmptyState>
    </div>
</template>
