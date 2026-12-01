<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Check,
    FlaskConical,
    Infinity as InfinityIcon,
    LockKeyhole,
    MessageCircle,
    ReceiptText,
    ShieldCheck,
} from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import MatchPhoto from '@/components/discovery/MatchPhoto.vue';
import SimilarityBadge from '@/components/discovery/SimilarityBadge.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { index as matchesIndex, show as showMatch } from '@/routes/matches';
import { store as storeUnlock } from '@/routes/unlocks';
import type { ProfileDetails, UnlockPrice } from '@/types/discovery';

type Props = {
    profile: ProfileDetails;
    price: UnlockPrice;
    provider: string;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Matches',
                href: matchesIndex(),
            },
            {
                title: 'Unlock profile',
                href: '#',
            },
        ],
    },
});

const processing = ref(false);

function pay(): void {
    if (processing.value) {
        return;
    }

    processing.value = true;

    // Nothing is sent: the server decides the price. On success it answers
    // with an external redirect to the provider's hosted checkout, so the
    // button stays disabled while the browser leaves this page.
    router.post(
        storeUnlock.url(props.profile.user_id),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                // An Inertia page came back instead: the payment did not start.
                processing.value = false;
            },
            onError: () => {
                processing.value = false;
            },
            onCancel: () => {
                processing.value = false;
            },
            onHttpException: () => {
                processing.value = false;
            },
            onNetworkError: () => {
                processing.value = false;
            },
        },
    );
}

// Returning with the browser's Back button may restore this page from the
// back/forward cache with the button still disabled.
function onPageShow(event: PageTransitionEvent): void {
    if (event.persisted) {
        processing.value = false;
    }
}

onMounted(() => window.addEventListener('pageshow', onPageShow));
onBeforeUnmount(() => window.removeEventListener('pageshow', onPageShow));
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <Head title="Unlock profile" />

        <div>
            <Button as-child variant="ghost" size="sm" class="-ml-2">
                <Link :href="showMatch(profile.user_id)">
                    <ArrowLeft aria-hidden="true" />
                    Back to profile
                </Link>
            </Button>
        </div>

        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div
                v-if="provider === 'sandbox'"
                class="flex items-start gap-3 rounded-xl border-2 border-dashed border-amber-500 bg-amber-50 p-4 text-amber-950 dark:border-amber-400 dark:bg-amber-500/10 dark:text-amber-100"
                role="status"
            >
                <FlaskConical
                    class="mt-0.5 size-5 shrink-0"
                    aria-hidden="true"
                />
                <div class="space-y-0.5">
                    <p class="font-semibold">
                        Sandbox mode — no real money will be charged
                    </p>
                    <p class="text-sm">
                        Payments are simulated in this environment. You will be
                        asked to approve or decline a test payment.
                    </p>
                </div>
            </div>

            <header class="space-y-1">
                <h1 class="text-2xl font-semibold tracking-tight">
                    Unlock this profile
                </h1>
                <p class="text-sm text-muted-foreground">
                    Review what you get before continuing to payment.
                </p>
            </header>

            <div
                class="grid gap-6 md:grid-cols-[minmax(0,1fr)_minmax(0,20rem)] md:items-start"
            >
                <section
                    aria-labelledby="checkout-includes"
                    class="space-y-5 rounded-2xl border bg-card p-5 shadow-xs"
                >
                    <div class="flex items-center gap-4">
                        <MatchPhoto
                            :url="profile.photo_url"
                            compact
                            eager
                            class="size-16 shrink-0 rounded-xl border"
                        />
                        <div class="min-w-0 space-y-1.5">
                            <p class="truncate font-medium">
                                {{ profile.label }}
                            </p>
                            <SimilarityBadge
                                v-if="profile.similarity"
                                :similarity="profile.similarity"
                            />
                        </div>
                    </div>

                    <div class="space-y-3 border-t pt-5">
                        <h2 id="checkout-includes" class="font-medium">
                            What you get
                        </h2>

                        <ul
                            v-if="profile.locked_fields.length > 0"
                            class="grid gap-2 sm:grid-cols-2"
                        >
                            <li
                                v-for="field in profile.locked_fields"
                                :key="field"
                                class="flex items-center gap-2 text-sm"
                            >
                                <Check
                                    class="size-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                                    aria-hidden="true"
                                />
                                {{ field }}
                            </li>
                        </ul>
                        <p v-else class="text-sm text-muted-foreground">
                            This person doesn't currently share any extra
                            profile details after unlocking.
                        </p>

                        <p
                            class="flex items-start gap-2 text-sm text-muted-foreground"
                        >
                            <MessageCircle
                                class="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            You can message this person in FaceMatch if they
                            accept messages.
                        </p>
                    </div>

                    <ul class="space-y-3 border-t pt-5 text-sm">
                        <li class="flex items-start gap-2">
                            <ReceiptText
                                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <span>
                                <span class="font-medium">
                                    One-time payment.
                                </span>
                                No subscription and no recurring charges.
                            </span>
                        </li>
                        <li class="flex items-start gap-2">
                            <InfinityIcon
                                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <span>
                                <span class="font-medium">
                                    Permanent access,
                                </span>
                                unless this person deletes their account or
                                changes their privacy settings. What you see
                                always follows their current choices.
                            </span>
                        </li>
                    </ul>
                </section>

                <section
                    aria-labelledby="checkout-summary"
                    class="space-y-5 rounded-2xl border bg-card p-5 shadow-xs"
                >
                    <h2 id="checkout-summary" class="font-medium">
                        Order summary
                    </h2>

                    <dl class="space-y-3 text-sm">
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="text-muted-foreground">
                                Profile unlock
                            </dt>
                            <dd class="tabular-nums">
                                {{ price.formatted }}
                            </dd>
                        </div>
                        <div
                            class="flex items-baseline justify-between gap-3 border-t pt-3 text-base font-semibold"
                        >
                            <dt>Total</dt>
                            <dd class="tabular-nums">
                                {{ price.formatted }}
                            </dd>
                        </div>
                    </dl>

                    <Button
                        type="button"
                        size="lg"
                        class="w-full"
                        :disabled="processing"
                        :aria-busy="processing"
                        @click="pay"
                    >
                        <Spinner v-if="processing" />
                        <LockKeyhole v-else aria-hidden="true" />
                        {{
                            processing
                                ? 'Redirecting to payment…'
                                : `Pay ${price.formatted}`
                        }}
                    </Button>

                    <p
                        class="flex items-start gap-2 text-xs leading-relaxed text-muted-foreground"
                    >
                        <ShieldCheck
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        Payment is handled on our payment provider's secure
                        page. Your card details never touch FaceMatch.
                    </p>
                </section>
            </div>
        </div>
    </div>
</template>
