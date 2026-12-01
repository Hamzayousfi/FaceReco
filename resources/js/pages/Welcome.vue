<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Check,
    EyeOff,
    FileCheck2,
    Fingerprint,
    ImageUp,
    LockKeyhole,
    LockOpen,
    MessageCircle,
    ScanFace,
    ShieldCheck,
    SlidersHorizontal,
    Trash2,
    UserPlus,
    UserRoundPen,
    Users,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { dashboard, login, register } from '@/routes';
import { privacy, terms } from '@/routes/legal';

const props = withDefaults(
    defineProps<{
        canRegister?: boolean;
    }>(),
    {
        canRegister: true,
    },
);

const page = usePage();
const isSignedIn = computed(() => page.props.auth.user !== null);

type Step = {
    title: string;
    description: string;
    icon: LucideIcon;
};

const steps: Step[] = [
    {
        title: 'Create your account',
        description:
            'Register with your email address and verify it. FaceMatch is for adults aged 18 and over.',
        icon: UserPlus,
    },
    {
        title: 'Set up your profile',
        description:
            'Add a display name and a few details, and decide who may see each one.',
        icon: UserRoundPen,
    },
    {
        title: 'Give explicit consent',
        description:
            'Nothing is analysed until you have read how face matching works and agreed to it.',
        icon: FileCheck2,
    },
    {
        title: 'Upload a photo of yourself',
        description:
            'One clear, front-facing photo. It is stored privately and turned into a facial embedding.',
        icon: ImageUp,
    },
    {
        title: 'See your matches',
        description:
            'We compare you only with other members who opted in, and show how similar you look.',
        icon: Users,
    },
    {
        title: 'Unlock a profile',
        description:
            'A small one-time fee reveals the details that member has chosen to share.',
        icon: LockOpen,
    },
    {
        title: 'Send a message',
        description:
            'After unlocking, start a conversation inside FaceMatch if that member accepts messages.',
        icon: MessageCircle,
    },
];

type PrivacyPromise = {
    title: string;
    description: string;
    icon: LucideIcon;
};

const privacyPromises: PrivacyPromise[] = [
    {
        title: 'Opt-in only',
        description:
            'Only registered members who explicitly consented are ever compared. We never scrape photos from the web or other services.',
        icon: ShieldCheck,
    },
    {
        title: 'Withdraw any time',
        description:
            'Withdraw your consent whenever you like. Your face data is deleted immediately and you disappear from everyone’s matches.',
        icon: Trash2,
    },
    {
        title: 'Private photo storage',
        description:
            'Your photos are kept in private storage and are never publicly listed. They are shown only to members you match with, on your terms.',
        icon: LockKeyhole,
    },
    {
        title: 'You control what is visible',
        description:
            'For your photo and for every profile detail, choose whether matches see it for free, only after unlocking, or never.',
        icon: SlidersHorizontal,
    },
    {
        title: 'No identifying strangers',
        description:
            'You may only upload photos of yourself, and results only ever contain other consenting members. FaceMatch is not a tool for looking someone up.',
        icon: EyeOff,
    },
    {
        title: 'No sensitive guesses',
        description:
            'We compare facial similarity and nothing else. We do not infer ethnicity, health, emotions or any other sensitive attribute.',
        icon: Fingerprint,
    },
];

const similarityLevels = ['Very similar', 'Similar', 'Moderate similarity'];

const freeFeatures = [
    'Create your account and discovery profile',
    'Upload photos and get matched',
    'Browse your matches and their similarity level',
    'See match photos when the owner allows it',
];

const unlockFeatures = [
    'Pay once per profile, with no subscription',
    'See the details that member chose to share after unlocking',
    'The exact price is always shown before you pay',
    'Details a member keeps hidden stay hidden',
];
</script>

<template>
    <PublicLayout :can-register="props.canRegister">
        <Head title="Find people who look like you" />

        <!-- Hero -->
        <section class="border-b">
            <div
                class="mx-auto grid w-full max-w-6xl gap-10 px-4 py-14 sm:px-6 sm:py-20 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,0.9fr)] lg:items-center lg:gap-16"
            >
                <div class="flex flex-col items-start gap-6">
                    <p
                        class="inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs font-medium text-muted-foreground"
                    >
                        <ShieldCheck class="size-3.5" aria-hidden="true" />
                        Consent first. Adults only.
                    </p>
                    <h1
                        class="text-4xl font-semibold tracking-tight text-balance sm:text-5xl"
                    >
                        Find people who look like you.
                    </h1>
                    <p
                        class="max-w-xl text-lg text-pretty text-muted-foreground"
                    >
                        FaceMatch compares a photo of you with photos of other
                        members who have chosen to take part, and shows you who
                        looks similar. Everyone you see has opted in, and so
                        have you.
                    </p>
                    <div
                        class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row"
                    >
                        <Button v-if="isSignedIn" as-child size="lg">
                            <Link :href="dashboard()"
                                >Go to your dashboard</Link
                            >
                        </Button>
                        <template v-else>
                            <Button v-if="props.canRegister" as-child size="lg">
                                <Link :href="register()">
                                    Create your account
                                </Link>
                            </Button>
                            <Button as-child variant="outline" size="lg">
                                <Link :href="login()">Log in</Link>
                            </Button>
                        </template>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        Free to join and browse. No photo is analysed without
                        your explicit consent.
                    </p>
                </div>

                <!-- An explanation of how results look, not sample profiles. -->
                <div
                    class="rounded-2xl border bg-card p-6 text-card-foreground shadow-sm sm:p-8"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground"
                        >
                            <ScanFace class="size-5" aria-hidden="true" />
                        </span>
                        <h2 class="text-base font-medium">
                            How similarity is shown
                        </h2>
                    </div>
                    <p class="mt-4 text-sm text-muted-foreground">
                        Each match is described with a plain-language level. We
                        never present a score as a probability or claim that two
                        people are the same person or related.
                    </p>
                    <ul class="mt-5 grid gap-2">
                        <li
                            v-for="level in similarityLevels"
                            :key="level"
                            class="flex items-center gap-3 rounded-lg border px-4 py-3 text-sm font-medium"
                        >
                            <span
                                class="size-2 shrink-0 rounded-full bg-foreground"
                                aria-hidden="true"
                            />
                            {{ level }}
                        </li>
                    </ul>
                    <p class="mt-5 text-xs text-muted-foreground">
                        Looking alike is just that: a resemblance between two
                        photos.
                    </p>
                </div>
            </div>
        </section>

        <!-- How it works -->
        <section class="border-b" aria-labelledby="how-it-works">
            <div class="mx-auto w-full max-w-6xl px-4 py-14 sm:px-6 sm:py-20">
                <div class="max-w-2xl">
                    <h2
                        id="how-it-works"
                        class="text-2xl font-semibold tracking-tight sm:text-3xl"
                    >
                        How it works
                    </h2>
                    <p class="mt-3 text-muted-foreground">
                        Seven steps, and you are in control at every one of
                        them.
                    </p>
                </div>

                <ol class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <li
                        v-for="(step, index) in steps"
                        :key="step.title"
                        class="flex flex-col gap-3 rounded-xl border bg-card p-5 text-card-foreground"
                    >
                        <div class="flex items-center justify-between">
                            <span
                                class="flex size-9 items-center justify-center rounded-lg bg-muted"
                            >
                                <component
                                    :is="step.icon"
                                    class="size-4.5"
                                    aria-hidden="true"
                                />
                            </span>
                            <span
                                class="text-sm font-medium text-muted-foreground tabular-nums"
                            >
                                <span class="sr-only">Step</span>
                                {{ index + 1 }}
                            </span>
                        </div>
                        <h3 class="font-medium">{{ step.title }}</h3>
                        <p class="text-sm text-muted-foreground">
                            {{ step.description }}
                        </p>
                    </li>
                </ol>
            </div>
        </section>

        <!-- Privacy and consent -->
        <section class="border-b bg-muted/40" aria-labelledby="privacy-consent">
            <div class="mx-auto w-full max-w-6xl px-4 py-14 sm:px-6 sm:py-20">
                <div class="max-w-2xl">
                    <p class="text-sm font-medium text-muted-foreground">
                        Privacy and consent
                    </p>
                    <h2
                        id="privacy-consent"
                        class="mt-2 text-2xl font-semibold tracking-tight text-balance sm:text-3xl"
                    >
                        Your face is biometric data. We treat it that way.
                    </h2>
                    <p class="mt-3 text-muted-foreground">
                        Face matching is switched off until you turn it on, and
                        you can turn it off again whenever you want.
                    </p>
                </div>

                <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <li
                        v-for="promise in privacyPromises"
                        :key="promise.title"
                        class="flex flex-col gap-3 rounded-xl border bg-background p-5"
                    >
                        <span
                            class="flex size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground"
                        >
                            <component
                                :is="promise.icon"
                                class="size-4.5"
                                aria-hidden="true"
                            />
                        </span>
                        <h3 class="font-medium">{{ promise.title }}</h3>
                        <p class="text-sm text-muted-foreground">
                            {{ promise.description }}
                        </p>
                    </li>
                </ul>

                <p class="mt-8 max-w-2xl text-sm text-muted-foreground">
                    The details are in our
                    <Link
                        :href="privacy()"
                        class="font-medium text-foreground underline underline-offset-4"
                        >privacy policy</Link
                    >
                    and
                    <Link
                        :href="terms()"
                        class="font-medium text-foreground underline underline-offset-4"
                        >terms of service</Link
                    >.
                </p>
            </div>
        </section>

        <!-- Pricing -->
        <section class="border-b" aria-labelledby="pricing">
            <div class="mx-auto w-full max-w-6xl px-4 py-14 sm:px-6 sm:py-20">
                <div class="max-w-2xl">
                    <h2
                        id="pricing"
                        class="text-2xl font-semibold tracking-tight sm:text-3xl"
                    >
                        Simple, honest pricing
                    </h2>
                    <p class="mt-3 text-muted-foreground">
                        Joining and browsing are free. You only pay if you
                        decide to unlock someone’s profile.
                    </p>
                </div>

                <div class="mt-10 grid gap-4 lg:grid-cols-2">
                    <div
                        class="flex flex-col gap-5 rounded-xl border bg-card p-6 text-card-foreground"
                    >
                        <div>
                            <h3 class="text-lg font-medium">Browsing</h3>
                            <p class="mt-1 text-2xl font-semibold">Free</p>
                        </div>
                        <ul class="grid gap-3 text-sm">
                            <li
                                v-for="feature in freeFeatures"
                                :key="feature"
                                class="flex items-start gap-3"
                            >
                                <Check
                                    class="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>{{ feature }}</span>
                            </li>
                        </ul>
                    </div>

                    <div
                        class="flex flex-col gap-5 rounded-xl border bg-card p-6 text-card-foreground"
                    >
                        <div>
                            <h3 class="text-lg font-medium">
                                Unlocking a profile
                            </h3>
                            <p class="mt-1 text-2xl font-semibold">
                                A small one-time fee
                            </p>
                        </div>
                        <ul class="grid gap-3 text-sm">
                            <li
                                v-for="feature in unlockFeatures"
                                :key="feature"
                                class="flex items-start gap-3"
                            >
                                <Check
                                    class="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>{{ feature }}</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <!-- Call to action -->
        <section aria-labelledby="get-started">
            <div
                class="mx-auto flex w-full max-w-6xl flex-col items-start gap-6 px-4 py-14 sm:px-6 sm:py-20"
            >
                <h2
                    id="get-started"
                    class="max-w-2xl text-2xl font-semibold tracking-tight text-balance sm:text-3xl"
                >
                    Curious who looks like you?
                </h2>
                <p class="max-w-xl text-muted-foreground">
                    Create an account, read the consent notice, and decide for
                    yourself whether to take part.
                </p>
                <div class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                    <Button v-if="isSignedIn" as-child size="lg">
                        <Link :href="dashboard()">Go to your dashboard</Link>
                    </Button>
                    <template v-else>
                        <Button v-if="props.canRegister" as-child size="lg">
                            <Link :href="register()">Create your account</Link>
                        </Button>
                        <Button as-child variant="outline" size="lg">
                            <Link :href="login()"
                                >I already have an account</Link
                            >
                        </Button>
                    </template>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>
