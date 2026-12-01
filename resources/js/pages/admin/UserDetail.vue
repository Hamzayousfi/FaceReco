<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ShieldAlert, ShieldCheck, ShieldOff } from '@lucide/vue';
import { computed, ref } from 'vue';
import ReasonDialog from '@/components/admin/ReasonDialog.vue';
import {
    countryName,
    formatDateTime,
    humanize,
} from '@/components/discovery/format';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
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
import { index as usersIndex, reinstate, suspend } from '@/routes/admin/users';
import type { AdminUserDetail } from '@/types/admin';

type Props = {
    user: AdminUserDetail;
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
                    {
                        title: 'Account',
                        href: '#',
                    },
                ],
            },
        ],
        AdminLayout,
    ],
});

const page = usePage();

const isSelf = computed(() => page.props.auth.user?.id === props.user.id);
const isAdministrator = computed(() => props.user.role === 'administrator');
const isSuspended = computed(() => props.user.status === 'suspended');

// The server refuses to suspend administrators and your own account.
const canSuspend = computed(
    () => !isSuspended.value && !isSelf.value && !isAdministrator.value,
);

const suspendOpen = ref(false);
const reinstateOpen = ref(false);
const reinstating = ref(false);

function reinstateUser(): void {
    router.post(
        reinstate.url(props.user.id),
        {},
        {
            preserveScroll: true,
            onStart: () => {
                reinstating.value = true;
            },
            onFinish: () => {
                reinstating.value = false;
            },
        },
    );
}

const numberFormatter = new Intl.NumberFormat();

const counts = computed(() => [
    { label: 'Photos', value: props.user.photos_count },
    { label: 'Unlocks bought', value: props.user.unlocks_count },
    { label: 'Payments', value: props.user.payments_count },
    { label: 'Reports received', value: props.user.reports_received },
]);
</script>

<template>
    <div class="flex flex-col gap-6">
        <Head :title="`${user.name} · Admin`" />

        <div>
            <Button as-child variant="ghost" size="sm" class="-ml-2">
                <Link :href="usersIndex()">
                    <ArrowLeft aria-hidden="true" />
                    All users
                </Link>
            </Button>
        </div>

        <header
            class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
        >
            <div class="min-w-0 space-y-2">
                <h1 class="text-2xl font-semibold tracking-tight break-words">
                    {{ user.name }}
                </h1>
                <div class="flex flex-wrap items-center gap-2">
                    <StatusBadge :status="user.status" />
                    <Badge v-if="isAdministrator" variant="secondary">
                        Administrator
                    </Badge>
                    <Badge v-if="isSelf" variant="outline">You</Badge>
                </div>
            </div>

            <div class="flex shrink-0 flex-wrap gap-2">
                <Button
                    v-if="isSuspended"
                    :disabled="reinstating"
                    @click="reinstateOpen = true"
                >
                    <ShieldCheck aria-hidden="true" />
                    Reinstate account
                </Button>
                <Button
                    v-else-if="canSuspend"
                    variant="destructive"
                    @click="suspendOpen = true"
                >
                    <ShieldOff aria-hidden="true" />
                    Suspend account
                </Button>
            </div>
        </header>

        <p
            v-if="!isSuspended && !canSuspend"
            class="rounded-lg border bg-muted/40 px-4 py-3 text-sm text-muted-foreground"
        >
            {{
                isSelf
                    ? 'You cannot suspend your own account.'
                    : 'Administrator accounts cannot be suspended from here.'
            }}
        </p>

        <section
            v-if="isSuspended"
            aria-labelledby="suspension-heading"
            class="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-red-900 dark:border-red-400/30 dark:bg-red-500/10 dark:text-red-100"
        >
            <ShieldAlert class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            <div class="min-w-0 space-y-1 text-sm">
                <h2 id="suspension-heading" class="font-semibold">
                    This account is suspended
                </h2>
                <p v-if="user.suspended_at">
                    Since
                    <time :datetime="user.suspended_at">
                        {{ formatDateTime(user.suspended_at) }}
                    </time>
                </p>
                <p v-if="user.suspension_reason" class="break-words">
                    <span class="font-medium">Reason:</span>
                    {{ user.suspension_reason }}
                </p>
            </div>
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <section
                aria-labelledby="account-heading"
                class="rounded-xl border bg-card p-5 shadow-xs"
            >
                <h2 id="account-heading" class="font-medium">Account</h2>
                <dl
                    class="mt-4 grid grid-cols-[minmax(0,10rem)_minmax(0,1fr)] gap-x-4 gap-y-3 text-sm"
                >
                    <dt class="text-muted-foreground">Email</dt>
                    <dd class="break-all">
                        {{ user.email }}
                        <span class="text-muted-foreground">
                            ({{
                                user.email_verified ? 'verified' : 'unverified'
                            }})
                        </span>
                    </dd>

                    <dt class="text-muted-foreground">Username</dt>
                    <dd class="break-all">
                        {{ user.username ? `@${user.username}` : '—' }}
                    </dd>

                    <dt class="text-muted-foreground">Country</dt>
                    <dd>{{ countryName(user.country) || '—' }}</dd>

                    <dt class="text-muted-foreground">Role</dt>
                    <dd>{{ humanize(user.role) }}</dd>

                    <dt class="text-muted-foreground">Biometric consent</dt>
                    <dd>
                        {{ user.has_biometric_consent ? 'Given' : 'Not given' }}
                    </dd>

                    <dt class="text-muted-foreground">Joined</dt>
                    <dd>{{ formatDateTime(user.created_at) }}</dd>

                    <dt class="text-muted-foreground">Last active</dt>
                    <dd>{{ formatDateTime(user.last_active_at) }}</dd>

                    <dt class="text-muted-foreground">Account ID</dt>
                    <dd class="font-mono text-xs break-all">{{ user.id }}</dd>
                </dl>
            </section>

            <section
                aria-labelledby="activity-heading"
                class="rounded-xl border bg-card p-5 shadow-xs"
            >
                <h2 id="activity-heading" class="font-medium">Activity</h2>
                <dl class="mt-4 grid grid-cols-2 gap-4">
                    <div
                        v-for="count in counts"
                        :key="count.label"
                        class="rounded-lg border bg-background p-3"
                    >
                        <dt class="text-xs text-muted-foreground">
                            {{ count.label }}
                        </dt>
                        <dd class="text-2xl font-semibold tabular-nums">
                            {{ numberFormatter.format(count.value) }}
                        </dd>
                    </div>
                </dl>
            </section>
        </div>

        <section aria-labelledby="photos-heading" class="space-y-3">
            <div class="space-y-1">
                <h2 id="photos-heading" class="font-medium">
                    Photo processing
                </h2>
                <p class="text-sm text-muted-foreground">
                    Processing status only. Photos and biometric data are never
                    shown in the admin area.
                </p>
            </div>

            <div
                v-if="user.photo_statuses.length > 0"
                class="rounded-xl border"
            >
                <Table>
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="px-4">Photo ID</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Failure code</TableHead>
                            <TableHead class="px-4">Uploaded</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="photo in user.photo_statuses"
                            :key="photo.id"
                        >
                            <TableCell class="px-4 font-mono text-xs">
                                {{ photo.id }}
                            </TableCell>
                            <TableCell>
                                <StatusBadge :status="photo.status" />
                            </TableCell>
                            <TableCell class="font-mono text-xs">
                                {{ photo.failure_code ?? '—' }}
                            </TableCell>
                            <TableCell class="px-4 text-muted-foreground">
                                {{ formatDateTime(photo.created_at) }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
            <p
                v-else
                class="rounded-xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
            >
                This user has not uploaded any photos.
            </p>
        </section>

        <ReasonDialog
            v-model:open="suspendOpen"
            :title="`Suspend ${user.name}?`"
            :url="suspend.url(user.id)"
            confirm-label="Suspend account"
            reason-label="Reason for suspension"
            placeholder="What happened, and which rule was broken?"
            :max-length="500"
            destructive
        >
            The user is signed out everywhere, loses access to FaceMatch and is
            hidden from other members' matches. You can reinstate the account
            later.
        </ReasonDialog>

        <ConfirmDialog
            v-model:open="reinstateOpen"
            :title="`Reinstate ${user.name}?`"
            confirm-label="Reinstate account"
            @confirm="reinstateUser"
        >
            The account becomes active again and can take part in matching once
            more. The suspension reason is cleared.
        </ConfirmDialog>
    </div>
</template>
