<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { CircleCheck, CircleX, Clock, RotateCcw, Undo2 } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { formatDateTime } from '@/components/discovery/format';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { index as matchesIndex, show as showMatch } from '@/routes/matches';
import { index as paymentsIndex } from '@/routes/payments';
import { create as createUnlock } from '@/routes/unlocks';
import type { PaymentSummary } from '@/types/discovery';

type Props = {
    payment: PaymentSummary;
    /** The member came back from the provider through its "cancel" link. */
    cancelled: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Payments',
                href: paymentsIndex(),
            },
            {
                title: 'Payment result',
                href: '#',
            },
        ],
    },
});

type View = 'succeeded' | 'failed' | 'cancelled' | 'pending' | 'refunded';

const isOpen = computed(
    () =>
        props.payment.status === 'pending' ||
        props.payment.status === 'processing',
);

const view = computed<View>(() => {
    switch (props.payment.status) {
        case 'succeeded':
            return 'succeeded';
        case 'refunded':
            return 'refunded';
        case 'failed':
            return 'failed';
        case 'pending':
            // Nothing was submitted to the provider, so there is nothing to wait for.
            return props.cancelled ? 'cancelled' : 'pending';
        default:
            return 'pending';
    }
});

// The redirect back from the provider proves nothing, so keep asking the
// server (which asks the provider) until the payment settles.
const POLL_INTERVAL = 3000;
const MAX_ATTEMPTS = 60;
const MAX_ATTEMPTS_WHEN_CANCELLED = 5;

const attempts = ref(0);
const gaveUp = ref(false);

const { start, stop } = usePoll(
    POLL_INTERVAL,
    {
        only: ['payment'],
        // A hiccup while polling should not interrupt with an error overlay.
        onHttpException: () => false,
        onNetworkError: () => false,
        onFinish: () => {
            attempts.value += 1;

            const limit = props.cancelled
                ? MAX_ATTEMPTS_WHEN_CANCELLED
                : MAX_ATTEMPTS;

            if (attempts.value >= limit) {
                gaveUp.value = true;
                stop();
            }
        },
    },
    // "rest" waits for one check to finish before scheduling the next.
    { autoStart: false, mode: 'rest' },
);

function resume(): void {
    attempts.value = 0;
    gaveUp.value = false;
    start();
}

onMounted(() => {
    if (isOpen.value) {
        start();
    }
});

watch(isOpen, (open) => {
    if (!open) {
        stop();
    }
});

const title = computed(() => {
    switch (view.value) {
        case 'succeeded':
            return 'Profile unlocked';
        case 'failed':
            return 'Payment failed';
        case 'cancelled':
            return 'Payment cancelled';
        case 'refunded':
            return 'Payment refunded';
        default:
            return 'Confirming your payment…';
    }
});
</script>

<template>
    <div
        class="flex h-full flex-1 flex-col items-center justify-center p-4 md:p-6"
    >
        <Head :title="title" />

        <div
            class="w-full max-w-md rounded-2xl border bg-card p-6 text-center shadow-sm sm:p-8"
            aria-live="polite"
        >
            <!-- Succeeded -->
            <template v-if="view === 'succeeded'">
                <span
                    class="mx-auto flex size-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300"
                >
                    <CircleCheck class="size-7" aria-hidden="true" />
                </span>
                <h1 class="mt-5 text-2xl font-semibold tracking-tight">
                    Profile unlocked
                </h1>
                <p class="mt-2 text-sm text-muted-foreground">
                    Your payment of
                    <span class="font-medium text-foreground">
                        {{ payment.amount }}
                    </span>
                    was confirmed. You can now see the details this person
                    shares with people who unlock them.
                </p>

                <div class="mt-6 flex flex-col gap-2">
                    <Button v-if="payment.target_user_id" as-child size="lg">
                        <Link :href="showMatch(payment.target_user_id)">
                            View profile
                        </Link>
                    </Button>
                    <Button v-else as-child size="lg">
                        <Link :href="matchesIndex()">Back to matches</Link>
                    </Button>
                    <Button as-child variant="ghost">
                        <Link :href="paymentsIndex()">Payment history</Link>
                    </Button>
                </div>
            </template>

            <!-- Failed or cancelled -->
            <template v-else-if="view === 'failed' || view === 'cancelled'">
                <span
                    class="mx-auto flex size-14 items-center justify-center rounded-full bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300"
                >
                    <CircleX class="size-7" aria-hidden="true" />
                </span>
                <h1 class="mt-5 text-2xl font-semibold tracking-tight">
                    {{ title }}
                </h1>
                <p class="mt-2 text-sm text-muted-foreground">
                    <template v-if="view === 'cancelled'">
                        You left the payment page before completing the payment.
                    </template>
                    <template v-else>
                        The payment provider could not complete this payment.
                    </template>
                    <span class="font-medium text-foreground">
                        You have not been charged.
                    </span>
                </p>
                <p
                    v-if="view === 'failed' && payment.failure_reason"
                    class="mt-4 rounded-lg border bg-muted/50 px-3 py-2 text-left text-sm break-words"
                >
                    <span class="text-muted-foreground">Reason:</span>
                    {{ payment.failure_reason }}
                </p>

                <div class="mt-6 flex flex-col gap-2">
                    <Button v-if="payment.target_user_id" as-child size="lg">
                        <Link :href="createUnlock(payment.target_user_id)">
                            <RotateCcw aria-hidden="true" />
                            Try again
                        </Link>
                    </Button>
                    <Button
                        as-child
                        :variant="payment.target_user_id ? 'ghost' : 'default'"
                    >
                        <Link :href="matchesIndex()">Back to matches</Link>
                    </Button>
                </div>
            </template>

            <!-- Refunded -->
            <template v-else-if="view === 'refunded'">
                <span
                    class="mx-auto flex size-14 items-center justify-center rounded-full bg-muted text-muted-foreground"
                >
                    <Undo2 class="size-7" aria-hidden="true" />
                </span>
                <h1 class="mt-5 text-2xl font-semibold tracking-tight">
                    Payment refunded
                </h1>
                <p class="mt-2 text-sm text-muted-foreground">
                    This payment of
                    <span class="font-medium text-foreground">
                        {{ payment.amount }}
                    </span>
                    was refunded. Any access it paid for is no longer active.
                </p>
                <p
                    v-if="payment.refunded_at"
                    class="mt-2 text-sm text-muted-foreground"
                >
                    Refunded on
                    <time :datetime="payment.refunded_at">
                        {{ formatDateTime(payment.refunded_at) }}
                    </time>
                </p>

                <div class="mt-6 flex flex-col gap-2">
                    <Button as-child size="lg">
                        <Link :href="paymentsIndex()">Payment history</Link>
                    </Button>
                    <Button as-child variant="ghost">
                        <Link :href="matchesIndex()">Back to matches</Link>
                    </Button>
                </div>
            </template>

            <!-- Pending or processing -->
            <template v-else>
                <span
                    class="mx-auto flex size-14 items-center justify-center rounded-full bg-muted text-muted-foreground"
                >
                    <Clock v-if="gaveUp" class="size-7" aria-hidden="true" />
                    <Spinner v-else class="size-7" />
                </span>
                <h1 class="mt-5 text-2xl font-semibold tracking-tight">
                    Confirming your payment…
                </h1>
                <p v-if="!gaveUp" class="mt-2 text-sm text-muted-foreground">
                    We're waiting for the payment provider to confirm your
                    payment of
                    <span class="font-medium text-foreground">
                        {{ payment.amount }}</span
                    >. This page updates automatically — you don't need to
                    refresh or pay again.
                </p>
                <p v-else class="mt-2 text-sm text-muted-foreground">
                    The confirmation is taking longer than expected. Please
                    don't pay again: the profile unlocks automatically as soon
                    as the payment is confirmed, and you can follow its status
                    in your payment history.
                </p>

                <div class="mt-6 flex flex-col gap-2">
                    <Button v-if="gaveUp" size="lg" @click="resume">
                        <RotateCcw aria-hidden="true" />
                        Check again
                    </Button>
                    <Button as-child variant="ghost">
                        <Link :href="paymentsIndex()">Payment history</Link>
                    </Button>
                </div>
            </template>
        </div>
    </div>
</template>
