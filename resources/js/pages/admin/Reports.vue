<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Flag, MessageSquareText, UserRound, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import FilterSelect from '@/components/admin/FilterSelect.vue';
import PersonCell from '@/components/admin/PersonCell.vue';
import {
    formatDateTime,
    reportReasonLabel,
} from '@/components/discovery/format';
import PaginationLinks from '@/components/discovery/PaginationLinks.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/admin/Layout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard as adminDashboard } from '@/routes/admin';
import {
    index as reportsIndex,
    update as updateReport,
} from '@/routes/admin/reports';
import type {
    AdminReport,
    AdminReportFilters,
    ReportStatus,
} from '@/types/admin';
import type { Paginated } from '@/types/discovery';

type Props = {
    reports: Paginated<AdminReport>;
    filters: AdminReportFilters;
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
                        title: 'Reports',
                        href: reportsIndex(),
                    },
                ],
            },
        ],
        AdminLayout,
    ],
});

// --- Filters -----------------------------------------------------------------

const statusOptions = [
    { value: 'open', label: 'Open' },
    { value: 'reviewing', label: 'Reviewing' },
    { value: 'resolved', label: 'Resolved' },
    { value: 'dismissed', label: 'Dismissed' },
];

const typeOptions = [
    { value: 'profile', label: 'Profile' },
    { value: 'message', label: 'Message' },
];

const status = ref<string>(props.filters.status);
const type = ref<string>(props.filters.type);

watch(
    () => props.filters,
    (filters) => {
        status.value = filters.status;
        type.value = filters.type;
    },
);

const hasFilters = computed(
    () => props.filters.status !== '' || props.filters.type !== '',
);

function apply(): void {
    const query: Record<string, string> = {};

    if (status.value !== '') {
        query.status = status.value;
    }

    if (type.value !== '') {
        query.type = type.value;
    }

    router.get(reportsIndex.url(), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function clear(): void {
    status.value = '';
    type.value = '';
    apply();
}

// --- Changing a report's status ----------------------------------------------

type Decision = Exclude<ReportStatus, 'open'>;

const decisions: Record<
    Decision,
    { action: string; title: string; description: string }
> = {
    reviewing: {
        action: 'Mark as reviewing',
        title: 'Mark this report as under review?',
        description:
            'Shows other administrators that someone is looking into it.',
    },
    resolved: {
        action: 'Resolve',
        title: 'Resolve this report?',
        description:
            'Use this when the report was justified and you have dealt with it. Resolving does not suspend the account: do that from the user page if needed.',
    },
    dismissed: {
        action: 'Dismiss',
        title: 'Dismiss this report?',
        description:
            'Use this when no rule was broken or there is nothing to act on.',
    },
};

/** The status changes offered for a report in the given state. */
function decisionsFor(report: AdminReport): Decision[] {
    switch (report.status) {
        case 'open':
            return ['reviewing', 'resolved', 'dismissed'];
        case 'reviewing':
            return ['resolved', 'dismissed'];
        default:
            return ['reviewing'];
    }
}

const NOTE_MAX_LENGTH = 1000;

const dialogOpen = ref(false);
const selected = ref<AdminReport | null>(null);
const decision = ref<Decision>('reviewing');

const form = useForm<{ status: ReportStatus; resolution_note: string }>({
    status: 'reviewing',
    resolution_note: '',
});

function openDecision(report: AdminReport, next: Decision): void {
    selected.value = report;
    decision.value = next;
    form.clearErrors();
    form.status = next;
    // Saving replaces the stored note, so start from the existing one.
    form.resolution_note = report.resolution_note ?? '';
    dialogOpen.value = true;
}

function submit(): void {
    if (selected.value === null) {
        return;
    }

    form.transform((data) => ({
        status: data.status,
        resolution_note:
            data.resolution_note.trim() === ''
                ? null
                : data.resolution_note.trim(),
    })).patch(updateReport.url(selected.value.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
    });
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <Head title="Reports · Admin" />

        <PageHeader
            title="Reports"
            description="Reports members have filed about profiles and messages."
        />

        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-end"
            role="group"
            aria-label="Filter reports"
        >
            <FilterSelect
                v-model="status"
                label="Status"
                :options="statusOptions"
                all-label="All statuses"
                @update:model-value="apply"
            />
            <FilterSelect
                v-model="type"
                label="Type"
                :options="typeOptions"
                all-label="All types"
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

        <template v-if="reports.data.length > 0">
            <ul class="flex flex-col gap-4">
                <li v-for="report in reports.data" :key="report.id">
                    <article
                        class="rounded-xl border bg-card shadow-xs"
                        :aria-label="`${reportReasonLabel(report.reason)} report about ${report.reported_user.name}`"
                    >
                        <header
                            class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b px-4 py-3"
                        >
                            <h2 class="font-medium">
                                {{ reportReasonLabel(report.reason) }}
                            </h2>
                            <Badge variant="outline">
                                <MessageSquareText
                                    v-if="report.type === 'message'"
                                    aria-hidden="true"
                                />
                                <UserRound v-else aria-hidden="true" />
                                {{
                                    report.type === 'message'
                                        ? 'Message'
                                        : 'Profile'
                                }}
                            </Badge>
                            <StatusBadge :status="report.status" />
                            <time
                                v-if="report.created_at"
                                :datetime="report.created_at"
                                class="text-sm text-muted-foreground sm:ml-auto"
                            >
                                {{ formatDateTime(report.created_at) }}
                            </time>
                        </header>

                        <div class="grid gap-4 p-4 md:grid-cols-2">
                            <div class="space-y-1">
                                <p
                                    class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                                >
                                    Reported user
                                </p>
                                <div class="flex items-start gap-2 text-sm">
                                    <PersonCell
                                        :person="report.reported_user"
                                    />
                                    <StatusBadge
                                        v-if="
                                            report.reported_user.status ===
                                            'suspended'
                                        "
                                        status="suspended"
                                        class="shrink-0"
                                    />
                                </div>
                            </div>

                            <div class="space-y-1">
                                <p
                                    class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                                >
                                    Reported by
                                </p>
                                <div class="text-sm">
                                    <PersonCell :person="report.reporter" />
                                </div>
                            </div>

                            <div class="space-y-1 md:col-span-2">
                                <p
                                    class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                                >
                                    Details
                                </p>
                                <p
                                    v-if="report.details"
                                    class="text-sm break-words whitespace-pre-line"
                                >
                                    {{ report.details }}
                                </p>
                                <p v-else class="text-sm text-muted-foreground">
                                    No details were given.
                                </p>
                            </div>

                            <div
                                v-if="report.type === 'message'"
                                class="space-y-1 md:col-span-2"
                            >
                                <p
                                    class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                                >
                                    Reported message
                                </p>
                                <blockquote
                                    v-if="report.message_body !== null"
                                    class="rounded-lg border-l-4 bg-muted/50 px-3 py-2 text-sm break-words whitespace-pre-line"
                                >
                                    {{ report.message_body }}
                                </blockquote>
                                <p v-else class="text-sm text-muted-foreground">
                                    The message is no longer available.
                                </p>
                            </div>

                            <div
                                v-if="
                                    report.resolution_note || report.resolved_at
                                "
                                class="space-y-1 md:col-span-2"
                            >
                                <p
                                    class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                                >
                                    Resolution
                                </p>
                                <p
                                    v-if="report.resolution_note"
                                    class="text-sm break-words whitespace-pre-line"
                                >
                                    {{ report.resolution_note }}
                                </p>
                                <p
                                    v-if="report.resolved_at"
                                    class="text-sm text-muted-foreground"
                                >
                                    Closed
                                    <time :datetime="report.resolved_at">
                                        {{ formatDateTime(report.resolved_at) }}
                                    </time>
                                </p>
                            </div>
                        </div>

                        <footer
                            class="flex flex-wrap items-center gap-2 border-t px-4 py-3"
                        >
                            <Button
                                v-for="next in decisionsFor(report)"
                                :key="next"
                                size="sm"
                                :variant="
                                    next === 'resolved' ? 'default' : 'outline'
                                "
                                @click="openDecision(report, next)"
                            >
                                {{
                                    report.status === 'resolved' ||
                                    report.status === 'dismissed'
                                        ? 'Reopen for review'
                                        : decisions[next].action
                                }}
                            </Button>
                        </footer>
                    </article>
                </li>
            </ul>

            <PaginationLinks :paginator="reports" noun="reports" />
        </template>

        <EmptyState
            v-else
            :title="
                hasFilters ? 'No reports match these filters' : 'No reports'
            "
            :description="
                hasFilters
                    ? 'Try a different status or type.'
                    : 'Nothing has been reported yet.'
            "
        >
            <template #icon><Flag /></template>
            <template v-if="hasFilters" #action>
                <Button variant="outline" @click="clear">Clear filters</Button>
            </template>
        </EmptyState>

        <Dialog v-model:open="dialogOpen">
            <DialogContent>
                <form class="space-y-5" novalidate @submit.prevent="submit">
                    <DialogHeader class="space-y-2">
                        <DialogTitle>
                            {{ decisions[decision].title }}
                        </DialogTitle>
                        <DialogDescription>
                            {{ decisions[decision].description }}
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <Label for="resolution-note">
                                Resolution note
                                <span class="font-normal text-muted-foreground">
                                    (optional)
                                </span>
                            </Label>
                            <span
                                class="text-xs text-muted-foreground tabular-nums"
                                aria-hidden="true"
                            >
                                {{ form.resolution_note.length }}/{{
                                    NOTE_MAX_LENGTH
                                }}
                            </span>
                        </div>
                        <Textarea
                            id="resolution-note"
                            v-model="form.resolution_note"
                            rows="3"
                            :maxlength="NOTE_MAX_LENGTH"
                            placeholder="What did you find, and what did you do about it?"
                            class="max-h-48 min-h-20"
                            :aria-invalid="
                                form.errors.resolution_note ? true : undefined
                            "
                        />
                        <p class="text-xs text-muted-foreground">
                            Visible to administrators only. Saving replaces any
                            earlier note.
                        </p>
                        <InputError :message="form.errors.resolution_note" />
                        <InputError :message="form.errors.status" />
                    </div>

                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            @click="dialogOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="form.processing">
                            <Spinner v-if="form.processing" />
                            {{ decisions[decision].action }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
