<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { FlaskConical } from '@lucide/vue';
import { computed, ref } from 'vue';
import SandboxLayout from '@/components/discovery/SandboxLayout.vue';
import { Spinner } from '@/components/ui/spinner';
import type { SandboxPayment } from '@/types/discovery';

type Props = {
    payment: SandboxPayment;
};

defineProps<Props>();

// Rendered without the app chrome on purpose (see SandboxLayout).
defineOptions({
    layout: SandboxLayout,
});

type Outcome = 'approve' | 'decline';

const page = usePage();

// The decision is posted back to this page's own path, which is the
// `sandbox.checkout.update` route. The sandbox routes are only registered
// while the sandbox gateway is active, so their generated Wayfinder helpers
// do not exist in a production build and cannot be imported here.
const actionUrl = computed(() => page.url.split(/[?#]/)[0]);

const submitting = ref<Outcome | null>(null);

function decide(outcome: Outcome): void {
    if (submitting.value !== null) {
        return;
    }

    submitting.value = outcome;

    router.post(
        actionUrl.value,
        { outcome },
        {
            onFinish: () => {
                submitting.value = null;
            },
        },
    );
}
</script>

<template>
    <div
        class="w-full max-w-md border-2 border-dashed border-neutral-900 bg-white p-6 dark:border-neutral-100 dark:bg-neutral-900"
    >
        <Head title="Sandbox payment provider (test)" />

        <p
            class="inline-flex items-center gap-2 bg-neutral-900 px-2 py-1 text-xs font-bold tracking-widest text-amber-400 uppercase dark:bg-neutral-100 dark:text-neutral-900"
        >
            <FlaskConical class="size-4" aria-hidden="true" />
            Sandbox
        </p>

        <h1 class="mt-4 text-xl font-bold">Sandbox payment provider</h1>
        <p class="mt-2 text-sm">
            This page stands in for a real payment provider while FaceMatch runs
            in sandbox mode. It is not a real checkout: no card details are
            collected and no money is charged.
        </p>

        <dl
            class="mt-6 border-y-2 border-dashed border-neutral-400 py-4 text-sm"
        >
            <div class="flex items-baseline justify-between gap-4">
                <dt>Test amount</dt>
                <dd class="text-lg font-bold tabular-nums">
                    {{ payment.amount }}
                </dd>
            </div>
            <div class="mt-2 flex items-baseline justify-between gap-4">
                <dt class="shrink-0">Payment reference</dt>
                <dd class="min-w-0 text-xs break-all">{{ payment.id }}</dd>
            </div>
        </dl>

        <p class="mt-6 text-sm font-bold">
            Choose how this test payment should end:
        </p>

        <div class="mt-3 flex flex-col gap-3">
            <button
                type="button"
                class="inline-flex h-11 items-center justify-center gap-2 border-2 border-neutral-900 bg-emerald-600 px-4 text-sm font-bold text-white outline-none hover:bg-emerald-700 focus-visible:ring-4 focus-visible:ring-emerald-600/40 disabled:cursor-not-allowed disabled:opacity-60 dark:border-neutral-100"
                :disabled="submitting !== null"
                @click="decide('approve')"
            >
                <Spinner v-if="submitting === 'approve'" />
                Approve payment
            </button>
            <button
                type="button"
                class="inline-flex h-11 items-center justify-center gap-2 border-2 border-neutral-900 bg-white px-4 text-sm font-bold text-red-700 outline-none hover:bg-red-50 focus-visible:ring-4 focus-visible:ring-red-600/40 disabled:cursor-not-allowed disabled:opacity-60 dark:border-neutral-100 dark:bg-neutral-900 dark:text-red-300 dark:hover:bg-neutral-800"
                :disabled="submitting !== null"
                @click="decide('decline')"
            >
                <Spinner v-if="submitting === 'decline'" />
                Decline payment
            </button>
        </div>

        <p class="mt-6 text-xs text-neutral-600 dark:text-neutral-400">
            Either choice sends you back to FaceMatch, which then shows the
            simulated result.
        </p>
    </div>
</template>
