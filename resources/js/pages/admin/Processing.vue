<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Cpu, RotateCw, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import FilterSelect from '@/components/admin/FilterSelect.vue';
import PersonCell from '@/components/admin/PersonCell.vue';
import { formatDateTime } from '@/components/discovery/format';
import PaginationLinks from '@/components/discovery/PaginationLinks.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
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
import { index as processingIndex, retry } from '@/routes/admin/processing';
import type {
    AdminFailedJob,
    AdminProcessingFilters,
    AdminProcessingJob,
} from '@/types/admin';
import type { Paginated } from '@/types/discovery';

type Props = {
    jobs: Paginated<AdminProcessingJob>;
    filters: AdminProcessingFilters;
    failed_jobs: AdminFailedJob[];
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
                        title: 'AI processing',
                        href: processingIndex(),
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
    { value: 'processed', label: 'Processed' },
    { value: 'rejected', label: 'Rejected' },
    { value: 'failed', label: 'Failed' },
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
        processingIndex.url(),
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

const retrying = ref<string | null>(null);

function retryJob(job: AdminProcessingJob): void {
    if (retrying.value !== null) {
        return;
    }

    router.post(
        retry.url(job.photo_id),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                retrying.value = job.photo_id;
            },
            onFinish: () => {
                retrying.value = null;
            },
        },
    );
}
</script>

<template>
    <div class="flex flex-col gap-8">
        <Head title="AI processing · Admin" />

        <PageHeader
            title="AI processing"
            description="Face-processing jobs for uploaded photos. Only processing metadata is shown — never photos or embeddings."
        />

        <section aria-labelledby="jobs-heading" class="flex flex-col gap-4">
            <h2 id="jobs-heading" class="sr-only">Processing jobs</h2>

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

            <template v-if="jobs.data.length > 0">
                <div class="rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <TableHead class="px-4">User</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>Failure code</TableHead>
                                <TableHead class="text-right">
                                    Attempts
                                </TableHead>
                                <TableHead>Uploaded</TableHead>
                                <TableHead>Processed</TableHead>
                                <TableHead class="px-4 text-right">
                                    <span class="sr-only">Actions</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="job in jobs.data"
                                :key="job.photo_id"
                            >
                                <TableCell class="max-w-56 px-4">
                                    <PersonCell :person="job.user" />
                                </TableCell>
                                <TableCell>
                                    <StatusBadge :status="job.status" />
                                </TableCell>
                                <TableCell class="font-mono text-xs">
                                    {{ job.failure_code ?? '—' }}
                                </TableCell>
                                <TableCell class="text-right tabular-nums">
                                    {{ job.attempts }}
                                </TableCell>
                                <TableCell class="text-muted-foreground">
                                    {{ formatDateTime(job.uploaded_at) }}
                                </TableCell>
                                <TableCell class="text-muted-foreground">
                                    {{ formatDateTime(job.processed_at) }}
                                </TableCell>
                                <TableCell class="px-4 text-right">
                                    <Button
                                        v-if="job.can_retry"
                                        variant="outline"
                                        size="sm"
                                        :disabled="retrying !== null"
                                        @click="retryJob(job)"
                                    >
                                        <Spinner
                                            v-if="retrying === job.photo_id"
                                        />
                                        <RotateCw v-else aria-hidden="true" />
                                        Retry
                                        <span class="sr-only">
                                            processing for {{ job.user.name }}
                                        </span>
                                    </Button>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>

                <PaginationLinks :paginator="jobs" noun="photos" />
            </template>

            <EmptyState
                v-else
                :title="
                    hasFilters
                        ? 'No photos with this status'
                        : 'No photos have been uploaded yet'
                "
                :description="
                    hasFilters
                        ? 'Choose another status to see more processing jobs.'
                        : 'Processing jobs appear here when members upload photos.'
                "
            >
                <template #icon><Cpu /></template>
                <template v-if="hasFilters" #action>
                    <Button variant="outline" @click="clear">
                        Clear filter
                    </Button>
                </template>
            </EmptyState>
        </section>

        <section aria-labelledby="failed-heading" class="flex flex-col gap-4">
            <div class="space-y-1">
                <h2 id="failed-heading" class="text-lg font-semibold">
                    Failed queue jobs
                </h2>
                <p class="text-sm text-muted-foreground">
                    The most recent background jobs that ran out of retries,
                    across all queues. Use the queue monitor to inspect or retry
                    them.
                </p>
            </div>

            <div v-if="failed_jobs.length > 0" class="rounded-xl border">
                <Table>
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="px-4">Failed</TableHead>
                            <TableHead>Job</TableHead>
                            <TableHead>Queue</TableHead>
                            <TableHead class="px-4">Error</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="job in failed_jobs" :key="job.uuid">
                            <TableCell
                                class="px-4 align-top text-muted-foreground"
                            >
                                {{ formatDateTime(job.failed_at) }}
                            </TableCell>
                            <TableCell
                                class="max-w-64 align-top font-mono text-xs break-all whitespace-normal"
                            >
                                {{ job.job }}
                            </TableCell>
                            <TableCell class="align-top">
                                {{ job.queue }}
                            </TableCell>
                            <TableCell
                                class="max-w-md min-w-64 px-4 align-top text-xs break-words whitespace-normal text-muted-foreground"
                            >
                                {{ job.error }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
            <p
                v-else
                class="rounded-xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
            >
                No failed queue jobs.
            </p>
        </section>
    </div>
</template>
