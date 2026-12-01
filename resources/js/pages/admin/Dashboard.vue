<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Banknote,
    CircleAlert,
    Flag,
    ImageOff,
    Images,
    Loader,
    LockOpen,
    ScanFace,
    ShieldCheck,
    Undo2,
    UserCheck,
    UserRoundX,
    Users,
    UserX,
} from '@lucide/vue';
import StatCard from '@/components/admin/StatCard.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import AdminLayout from '@/layouts/admin/Layout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard as adminDashboard } from '@/routes/admin';
import { index as paymentsIndex } from '@/routes/admin/payments';
import { index as processingIndex } from '@/routes/admin/processing';
import { index as reportsIndex } from '@/routes/admin/reports';
import { index as unlocksIndex } from '@/routes/admin/unlocks';
import { index as usersIndex } from '@/routes/admin/users';
import type { AdminStats } from '@/types/admin';

type Props = {
    stats: AdminStats;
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
                ],
            },
        ],
        AdminLayout,
    ],
});
</script>

<template>
    <div class="flex flex-col gap-8">
        <Head title="Admin overview" />

        <PageHeader
            title="Overview"
            description="Current totals across accounts, photo processing, payments and moderation."
        />

        <section aria-labelledby="stats-members" class="space-y-3">
            <h2 id="stats-members" class="text-sm font-semibold">Members</h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                    label="Total users"
                    :value="stats.total_users"
                    :icon="Users"
                    :href="usersIndex()"
                    link-label="All users"
                />
                <StatCard
                    label="Active users"
                    :value="stats.active_users"
                    hint="Active in the last 30 days"
                    :icon="UserCheck"
                />
                <StatCard
                    label="Suspended users"
                    :value="stats.suspended_users"
                    :icon="UserX"
                    :href="usersIndex({ query: { status: 'suspended' } })"
                    link-label="Suspended accounts"
                />
                <StatCard
                    label="Opted in to matching"
                    :value="stats.opted_in_users"
                    hint="Members with active biometric consent"
                    :icon="ShieldCheck"
                />
            </div>
        </section>

        <section aria-labelledby="stats-matching" class="space-y-3">
            <h2 id="stats-matching" class="text-sm font-semibold">
                Photos and matching
            </h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                    label="Photos processed"
                    :value="stats.photos_processed"
                    :icon="Images"
                />
                <StatCard
                    label="Photos in progress"
                    :value="stats.photos_in_progress"
                    hint="Pending or processing"
                    :icon="Loader"
                    :href="processingIndex()"
                    link-label="AI processing"
                />
                <StatCard
                    label="Photos failed"
                    :value="stats.photos_failed"
                    hint="Failed or rejected"
                    tone="attention"
                    :icon="ImageOff"
                    :href="processingIndex({ query: { status: 'failed' } })"
                    link-label="Failed jobs"
                />
                <StatCard
                    label="Matches"
                    :value="stats.matches"
                    hint="Pairs of matched members"
                    :icon="ScanFace"
                />
            </div>
        </section>

        <section aria-labelledby="stats-payments" class="space-y-3">
            <h2 id="stats-payments" class="text-sm font-semibold">
                Unlocks and payments
            </h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                    label="Revenue"
                    :value="stats.revenue"
                    hint="Succeeded payments, per currency"
                    :icon="Banknote"
                    :href="paymentsIndex({ query: { status: 'succeeded' } })"
                    link-label="Succeeded payments"
                />
                <StatCard
                    label="Active unlocks"
                    :value="stats.unlocks"
                    :icon="LockOpen"
                    :href="unlocksIndex()"
                    link-label="All unlocks"
                />
                <StatCard
                    label="Payment failures"
                    :value="stats.payment_failures"
                    tone="attention"
                    :icon="CircleAlert"
                    :href="paymentsIndex({ query: { status: 'failed' } })"
                    link-label="Failed payments"
                />
                <StatCard
                    label="Refunds"
                    :value="stats.refunds"
                    :icon="Undo2"
                    :href="paymentsIndex({ query: { status: 'refunded' } })"
                    link-label="Refunded payments"
                />
            </div>
        </section>

        <section aria-labelledby="stats-moderation" class="space-y-3">
            <h2 id="stats-moderation" class="text-sm font-semibold">
                Moderation
            </h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                    label="Open reports"
                    :value="stats.open_reports"
                    hint="Open or under review"
                    tone="attention"
                    :icon="Flag"
                    :href="reportsIndex({ query: { status: 'open' } })"
                    link-label="Review reports"
                />
                <StatCard
                    label="Reported accounts"
                    :value="stats.reported_accounts"
                    hint="Accounts with an open or in-review report"
                    tone="attention"
                    :icon="UserRoundX"
                />
            </div>
        </section>
    </div>
</template>
