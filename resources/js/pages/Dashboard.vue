<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import type { InertiaLinkProps } from '@inertiajs/vue3';
import {
    ArrowRight,
    Check,
    FileCheck2,
    ImageUp,
    LockOpen,
    MailCheck,
    MessageCircle,
    UserRoundPen,
    Users,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { dashboard } from '@/routes';
import { show as showConsent } from '@/routes/consent';
import {
    edit as editDiscoveryProfile,
    setup as setupDiscoveryProfile,
} from '@/routes/discovery-profile';
import { index as matchesIndex } from '@/routes/matches';
import { index as messagesIndex } from '@/routes/messages';
import { index as photosIndex } from '@/routes/photos';
import { index as unlocksIndex } from '@/routes/unlocks';
import { notice as verificationNotice } from '@/routes/verification';
import type { DashboardPageProps } from '@/types/account';

const props = defineProps<DashboardPageProps>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

type StepState = 'done' | 'current' | 'upcoming';

type OnboardingStep = {
    key: string;
    title: string;
    description: string;
    icon: LucideIcon;
    href: NonNullable<InertiaLinkProps['href']>;
    actionLabel: string;
    reviewLabel: string;
    done: boolean;
    /** Extra status shown while the step is in progress, e.g. photo analysis. */
    status?: { value: string; label: string };
};

const photoIsProcessing = computed(
    () =>
        !props.onboarding.has_matching_photo &&
        (props.onboarding.latest_photo_status === 'pending' ||
            props.onboarding.latest_photo_status === 'processing'),
);

const photoStep = computed<
    Pick<OnboardingStep, 'description' | 'actionLabel' | 'status'>
>(() => {
    const status = props.onboarding.latest_photo_status;

    if (props.onboarding.has_matching_photo) {
        return {
            description:
                'Your matching photo is ready and is being used to find people who look like you.',
            actionLabel: 'Manage photos',
        };
    }

    if (status === 'pending' || status === 'processing') {
        return {
            description: props.onboarding.consent_granted
                ? 'We are analysing your photo. This usually takes a moment; this page updates by itself.'
                : 'Your photo is waiting. It will be analysed once you give biometric consent.',
            actionLabel: 'View photo',
            status: {
                value: status,
                label: props.onboarding.consent_granted
                    ? 'Being analysed'
                    : 'Waiting for consent',
            },
        };
    }

    if (status === 'rejected' || status === 'failed') {
        return {
            description:
                status === 'rejected'
                    ? 'Your last photo could not be used for matching. Open your photos to see why and upload another one.'
                    : 'We could not analyse your last photo. Open your photos to try again.',
            actionLabel: 'Fix photo',
            status: {
                value: status,
                label: 'Needs attention',
            },
        };
    }

    return {
        description:
            'Upload one clear, front-facing photo of yourself. It is stored privately.',
        actionLabel: 'Upload a photo',
    };
});

const steps = computed<OnboardingStep[]>(() => [
    {
        key: 'email',
        title: 'Verify your email address',
        description:
            'Confirm the address you registered with so we know how to reach you.',
        icon: MailCheck,
        href: verificationNotice(),
        actionLabel: 'Verify email',
        reviewLabel: 'Verified',
        done: props.onboarding.email_verified,
    },
    {
        key: 'profile',
        title: 'Complete your discovery profile',
        description:
            'Tell matches a little about yourself and choose who can see each detail.',
        icon: UserRoundPen,
        href: props.onboarding.profile_complete
            ? editDiscoveryProfile()
            : setupDiscoveryProfile(),
        actionLabel: 'Set up profile',
        reviewLabel: 'Edit profile',
        done: props.onboarding.profile_complete,
    },
    {
        key: 'consent',
        title: 'Give biometric consent',
        description:
            'Read how face matching works and decide whether to switch it on. You can withdraw at any time.',
        icon: FileCheck2,
        href: showConsent(),
        actionLabel: 'Review consent',
        reviewLabel: 'Manage consent',
        done: props.onboarding.consent_granted,
    },
    {
        key: 'photo',
        title: 'Upload a photo of yourself',
        icon: ImageUp,
        href: photosIndex(),
        reviewLabel: 'Manage photos',
        done: props.onboarding.has_matching_photo,
        ...photoStep.value,
    },
]);

const completedCount = computed(
    () => steps.value.filter((step) => step.done).length,
);
const isComplete = computed(() => completedCount.value === steps.value.length);
const progress = computed(() =>
    Math.round((completedCount.value / steps.value.length) * 100),
);
const currentStepKey = computed(
    () => steps.value.find((step) => !step.done)?.key ?? null,
);

function stateOf(step: OnboardingStep): StepState {
    if (step.done) {
        return 'done';
    }

    return step.key === currentStepKey.value ? 'current' : 'upcoming';
}

type StatCard = {
    key: string;
    label: string;
    value: number;
    description: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon: LucideIcon;
};

const statCards = computed<StatCard[]>(() => [
    {
        key: 'matches',
        label: 'Matches',
        value: props.stats.matches,
        description: 'Members who look similar to you',
        href: matchesIndex(),
        icon: Users,
    },
    {
        key: 'unlocked',
        label: 'Unlocked profiles',
        value: props.stats.unlocked,
        description: 'Profiles whose details you can see',
        href: unlocksIndex(),
        icon: LockOpen,
    },
    {
        key: 'messages',
        label: 'Unread messages',
        value: props.stats.unread_messages,
        description: 'New messages waiting for you',
        href: messagesIndex(),
        icon: MessageCircle,
    },
]);

// While a photo is being analysed, refresh the checklist and the counts so
// the page moves on by itself. Polling is capped so it never runs forever.
const MAX_POLLS = 40;
const pollCount = ref(0);

const { start, stop } = usePoll(
    3000,
    {
        only: ['onboarding', 'stats'],
        onFinish: () => {
            pollCount.value += 1;

            if (pollCount.value >= MAX_POLLS) {
                stop();
            }
        },
    },
    { autoStart: false },
);

const shouldPoll = computed(
    () => photoIsProcessing.value && props.onboarding.consent_granted,
);

function syncPolling(): void {
    if (shouldPoll.value) {
        pollCount.value = 0;
        start();
    } else {
        stop();
    }
}

onMounted(syncPolling);
watch(shouldPoll, syncPolling);
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <Head title="Dashboard" />

        <PageHeader
            title="Dashboard"
            :description="
                isComplete
                    ? 'Everything is set up. Here is what is happening on your account.'
                    : 'Finish setting up to start finding people who look like you.'
            "
        />

        <!-- Onboarding complete: lead with matches -->
        <section
            v-if="isComplete"
            class="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground sm:flex-row sm:items-center sm:justify-between"
            aria-labelledby="matches-cta"
        >
            <div class="space-y-1">
                <h2 id="matches-cta" class="text-lg font-medium">
                    {{
                        stats.matches > 0
                            ? 'Your matches are ready'
                            : 'We are looking for your matches'
                    }}
                </h2>
                <p class="max-w-xl text-sm text-muted-foreground">
                    <template v-if="stats.matches > 0">
                        See who looks like you. Browsing is free, and unlocking
                        a profile costs {{ unlock_price }} once.
                    </template>
                    <template v-else>
                        Nobody similar has been found yet. New matches appear as
                        more members join and opt in.
                    </template>
                </p>
            </div>
            <Button as-child size="lg" class="shrink-0">
                <Link :href="matchesIndex()" data-test="view-matches-button">
                    View your matches
                    <ArrowRight aria-hidden="true" />
                </Link>
            </Button>
        </section>

        <!-- Onboarding checklist -->
        <section
            v-else
            class="rounded-xl border bg-card text-card-foreground"
            aria-labelledby="onboarding-heading"
        >
            <div class="flex flex-col gap-3 border-b p-6">
                <div
                    class="flex flex-wrap items-baseline justify-between gap-2"
                >
                    <h2 id="onboarding-heading" class="text-lg font-medium">
                        Get started
                    </h2>
                    <p class="text-sm text-muted-foreground tabular-nums">
                        {{ completedCount }} of {{ steps.length }} steps done
                    </p>
                </div>
                <Progress
                    :model-value="progress"
                    aria-labelledby="onboarding-heading"
                    :aria-valuetext="`${completedCount} of ${steps.length} steps done`"
                />
            </div>

            <ol class="divide-y">
                <li
                    v-for="(step, index) in steps"
                    :key="step.key"
                    class="flex flex-col gap-4 p-6 sm:flex-row sm:items-center"
                    :aria-current="
                        stateOf(step) === 'current' ? 'step' : undefined
                    "
                    :data-test="`onboarding-step-${step.key}`"
                    :data-state="stateOf(step)"
                >
                    <div class="flex min-w-0 flex-1 items-start gap-4">
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-full border text-sm font-medium"
                            :class="{
                                'border-emerald-600 bg-emerald-600 text-white dark:border-emerald-500 dark:bg-emerald-500 dark:text-emerald-950':
                                    stateOf(step) === 'done',
                                'border-primary bg-primary text-primary-foreground':
                                    stateOf(step) === 'current',
                                'text-muted-foreground':
                                    stateOf(step) === 'upcoming',
                            }"
                            aria-hidden="true"
                        >
                            <Check v-if="step.done" class="size-4" />
                            <template v-else>{{ index + 1 }}</template>
                        </span>
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3
                                    class="font-medium"
                                    :class="{
                                        'text-muted-foreground':
                                            stateOf(step) === 'upcoming',
                                    }"
                                >
                                    {{ step.title }}
                                </h3>
                                <StatusBadge
                                    v-if="step.done"
                                    status="processed"
                                    label="Done"
                                />
                                <StatusBadge
                                    v-else-if="step.status"
                                    :status="step.status.value"
                                    :label="step.status.label"
                                />
                                <span v-else class="sr-only">
                                    {{
                                        stateOf(step) === 'current'
                                            ? '(next step)'
                                            : '(not started)'
                                    }}
                                </span>
                            </div>
                            <p class="text-sm text-muted-foreground">
                                {{ step.description }}
                            </p>
                        </div>
                    </div>

                    <div class="shrink-0 pl-13 sm:pl-0">
                        <Button
                            v-if="stateOf(step) === 'current'"
                            as-child
                            size="sm"
                        >
                            <Link :href="step.href">
                                {{ step.actionLabel }}
                                <ArrowRight aria-hidden="true" />
                            </Link>
                        </Button>
                        <Button
                            v-else-if="step.done && step.key !== 'email'"
                            as-child
                            variant="ghost"
                            size="sm"
                        >
                            <Link :href="step.href">{{
                                step.reviewLabel
                            }}</Link>
                        </Button>
                        <p
                            v-else-if="!step.done"
                            class="text-sm text-muted-foreground"
                        >
                            Complete the previous step first
                        </p>
                    </div>
                </li>
            </ol>
        </section>

        <!-- Stats -->
        <section aria-labelledby="stats-heading">
            <h2 id="stats-heading" class="sr-only">Your activity</h2>
            <ul class="grid gap-4 sm:grid-cols-3">
                <li v-for="card in statCards" :key="card.key">
                    <Link
                        :href="card.href"
                        class="group flex h-full flex-col gap-3 rounded-xl border bg-card p-5 text-card-foreground transition-colors outline-none hover:bg-accent/50 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        :data-test="`stat-${card.key}`"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-medium">{{
                                card.label
                            }}</span>
                            <component
                                :is="card.icon"
                                class="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </div>
                        <span
                            class="text-3xl font-semibold tracking-tight tabular-nums"
                            >{{ card.value }}</span
                        >
                        <span
                            class="flex items-center gap-1 text-sm text-muted-foreground"
                        >
                            {{ card.description }}
                            <ArrowRight
                                class="size-3.5 opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100"
                                aria-hidden="true"
                            />
                        </span>
                    </Link>
                </li>
            </ul>
        </section>

        <!-- Setup finished: quick links back to the things members manage -->
        <section
            v-if="isComplete"
            class="rounded-xl border p-5"
            aria-labelledby="manage-heading"
        >
            <h2 id="manage-heading" class="text-sm font-medium">
                Manage your account
            </h2>
            <ul class="mt-3 flex flex-wrap gap-2">
                <li
                    v-for="step in steps.filter((item) => item.key !== 'email')"
                    :key="step.key"
                >
                    <Button as-child variant="outline" size="sm">
                        <Link :href="step.href">
                            <component :is="step.icon" aria-hidden="true" />
                            {{ step.reviewLabel }}
                        </Link>
                    </Button>
                </li>
            </ul>
        </section>
    </div>
</template>
