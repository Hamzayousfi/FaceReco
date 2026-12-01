<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CreditCard, Undo2, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import FilterSelect from '@/components/admin/FilterSelect.vue';
import PersonCell from '@/components/admin/PersonCell.vue';
import ReasonDialog from '@/components/admin/ReasonDialog.vue';
import { formatDateTime, humanize } from '@/components/discovery/format';
import PaginationLinks from '@/components/discovery/PaginationLinks.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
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
import AdminLayout from '@/layouts/admin/Layout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard as adminDashboard } from '@/routes/admin';
import { index as paymentsIndex, refund } from '@/routes/admin/payments';
import type { AdminPayment, AdminPaymentFilters } from '@/types/admin';
import type { Paginated } from '@/types/discovery';

type Props = {
    payments: Paginated<AdminPayment>;
    filters: AdminPaymentFilters;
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
                        title: 'Payments',
                        href: paymentsIndex(),
                    },
                ],
            },
        ],
        AdminLayout,
    ],
});

const statusOptions = [
    { value: 'pending', label: 'Pending' },
    { value: 'processing', label: 'Processing' },
    { value: 'succeeded', label: 'Succeeded' },
    { value: 'failed', label: 'Failed' },
    { value: 'refunded', label: 'Refunded' },
];

const status = ref<string>(props.filters.status);

watch(
    () => props.filters.status,
    (value) => {
        status.value = value;
    },
);

const hasFilters = computed(() => props.filters.status !== '');

function apply(): void {
    router.get(
        paymentsIndex.url(),
        status.value === '' ? {} : { status: status.value },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function clear(): void {
    status.value = '';
    apply();
}

const refundOpen = ref(false);
const refunding = ref<AdminPayment | null>(null);

function openRefund(payment: AdminPayment): void {
    refunding.value = payment;
    refundOpen.value = true;
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <Head title="Payments · Admin" />

        <PageHeader
            title="Payments"
            description="Every unlock payment and its current state at the payment provider."
        />

        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <FilterSelect
                v-model="status"
                label="Status"
                :options="statusOptions"
                all-label="All statuses"
                @update:model-value="apply"
            />
            <Button
                v-if="hasFilters"
                type="button"
                variant="ghost"
                class="self-start sm:self-auto"
                @click="clear"
            >
                <X aria-hidden="true" />
                Clear
            </Button>
        </div>

        <template v-if="payments.data.length > 0">
            <div class="rounded-xl border">
                <Table>
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="px-4">Created</TableHead>
                            <TableHead>Buyer</TableHead>
                            <TableHead>Unlocked profile</TableHead>
                            <TableHead class="text-right">Amount</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Provider</TableHead>
                            <TableHead class="px-4 text-right">
                                <span class="sr-only">Actions</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="payment in payments.data"
                            :key="payment.id"
                        >
                            <TableCell class="px-4 align-top">
                                <div>
                                    {{ formatDateTime(payment.created_at) }}
                                </div>
                                <div
                                    v-if="payment.paid_at"
                                    class="text-xs text-muted-foreground"
                                >
                                    Paid {{ formatDateTime(payment.paid_at) }}
                                </div>
                                <div
                                    v-if="payment.refunded_at"
                                    class="text-xs text-muted-foreground"
                                >
                                    Refunded
                                    {{ formatDateTime(payment.refunded_at) }}
                                </div>
                            </TableCell>
                            <TableCell class="max-w-56 align-top">
                                <PersonCell :person="payment.buyer" />
                            </TableCell>
                            <TableCell class="max-w-48 align-top">
                                <PersonCell :person="payment.target" />
                            </TableCell>
                            <TableCell
                                class="text-right align-top font-medium tabular-nums"
                            >
                                {{ payment.amount }}
                            </TableCell>
                            <TableCell
                                class="max-w-64 align-top whitespace-normal"
                            >
                                <StatusBadge :status="payment.status" />
                                <p
                                    v-if="payment.failure_reason"
                                    class="mt-1 text-xs break-words text-muted-foreground"
                                >
                                    {{ payment.failure_reason }}
                                </p>
                                <p
                                    v-if="payment.refund_reason"
                                    class="mt-1 text-xs break-words text-muted-foreground"
                                >
                                    Refund reason: {{ payment.refund_reason }}
                                </p>
                            </TableCell>
                            <TableCell class="max-w-48 align-top">
                                <div>{{ humanize(payment.provider) }}</div>
                                <div
                                    v-if="payment.provider_reference"
                                    class="truncate font-mono text-xs text-muted-foreground"
                                    :title="payment.provider_reference"
                                >
                                    {{ payment.provider_reference }}
                                </div>
                            </TableCell>
                            <TableCell class="px-4 text-right align-top">
                                <Button
                                    v-if="payment.can_refund"
                                    variant="outline"
                                    size="sm"
                                    @click="openRefund(payment)"
                                >
                                    <Undo2 aria-hidden="true" />
                                    Refund
                                    <span class="sr-only">
                                        payment of {{ payment.amount }}
                                    </span>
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
            :title="
                hasFilters ? 'No payments with this status' : 'No payments yet'
            "
            :description="
                hasFilters
                    ? 'Choose another status to see more payments.'
                    : 'Payments appear here as soon as a member starts unlocking a profile.'
            "
        >
            <template #icon><CreditCard /></template>
            <template v-if="hasFilters" #action>
                <Button variant="outline" @click="clear">Clear filter</Button>
            </template>
        </EmptyState>

        <ReasonDialog
            v-if="refunding !== null"
            v-model:open="refundOpen"
            :title="`Refund ${refunding.amount}?`"
            :url="refund.url(refunding.id)"
            confirm-label="Refund payment"
            reason-label="Reason for the refund"
            :max-length="250"
            destructive
        >
            The full amount is returned to
            {{ refunding.buyer?.name ?? 'the buyer' }} through the payment
            provider and the unlock paid for with this payment is revoked, so
            they lose access to the unlocked profile. This cannot be undone.
        </ReasonDialog>
    </div>
</template>
