<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    CircleCheck,
    Clock,
    Eye,
    Info,
    ScanFace,
    ShieldOff,
    Sparkles,
    Trash2,
    TriangleAlert,
    Undo2,
    Users,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { destroy, show, store } from '@/routes/consent';
import { privacy as privacyPolicy } from '@/routes/legal';
import { index as photosIndex } from '@/routes/photos';
import { edit as editPrivacy } from '@/routes/privacy';
import { edit as editProfile } from '@/routes/profile';
import type { ConsentPageProps } from '@/types/account';

const props = defineProps<ConsentPageProps>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Consent & data',
                href: show(),
            },
        ],
    },
});

const isGranted = computed(() => props.consent.granted);

/** Consent exists, but for an older version of the notice. */
const isOutdated = computed(
    () =>
        props.consent.granted &&
        props.consent.policy_version !== props.consent.current_policy_version,
);

const showConsentForm = computed(() => !isGranted.value || isOutdated.value);

const form = useForm({
    accepted: false,
});

function grant(): void {
    form.submit(store(), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

const withdrawDialogOpen = ref(false);
const isWithdrawing = ref(false);

function withdraw(): void {
    isWithdrawing.value = true;

    router.delete(destroy.url(), {
        preserveScroll: true,
        onFinish: () => {
            isWithdrawing.value = false;
        },
    });
}

function formatDateTime(value: string | null): string | null {
    if (!value) {
        return null;
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? null
        : date.toLocaleString(undefined, {
              dateStyle: 'long',
              timeStyle: 'short',
          });
}

const grantedAt = computed(() => formatDateTime(props.consent.granted_at));
const withdrawnAt = computed(() =>
    formatDateTime(props.consent.last_withdrawn_at),
);
const deletedAt = computed(() =>
    formatDateTime(props.consent.biometric_data_deleted_at),
);

type NoticeSection = {
    id: string;
    title: string;
    icon: LucideIcon;
    paragraphs: string[];
};

const notice: NoticeSection[] = [
    {
        id: 'embedding',
        title: 'What a facial embedding is',
        icon: ScanFace,
        paragraphs: [
            'A facial embedding is a list of numbers that an automated model calculates from the face in your photo. It describes the shape of a face so that two faces can be compared.',
            'It is not a picture, but because it is derived from your face it is biometric data, which is why we ask for your explicit consent.',
        ],
    },
    {
        id: 'why',
        title: 'Why your photo is analysed',
        icon: Sparkles,
        paragraphs: [
            'For one purpose only: to find other FaceMatch members who look similar to you, and to let them find you.',
            'We do not use your face to work out your ethnicity, health, emotions or any other sensitive attribute, and we do not use it for advertising.',
        ],
    },
    {
        id: 'matching',
        title: 'How matching works',
        icon: Users,
        paragraphs: [
            'The embedding of the photo you choose for matching is compared with the embeddings of other members who have also consented and are discoverable. Nobody outside FaceMatch is ever compared, and we never collect photos from the internet.',
            'Results are shown as a level such as “Very similar”, “Similar” or “Moderate similarity”. That is an estimate of resemblance between two photos, not a probability and not proof of who someone is.',
        ],
    },
    {
        id: 'visible',
        title: 'What other members can see',
        icon: Eye,
        paragraphs: [
            'Members you match with can see that you look similar to them. They see your matching photo and your profile details only according to your visibility settings: for free, only after unlocking your profile, or never.',
            'Nobody ever sees your facial embedding, your date of birth or your account email address.',
        ],
    },
    {
        id: 'retention',
        title: 'How long your biometric data is kept',
        icon: Clock,
        paragraphs: [
            'Your facial embeddings are kept until you withdraw this consent, delete the photo they came from, or delete your account. In each case they are deleted immediately.',
        ],
    },
    {
        id: 'withdraw',
        title: 'How to withdraw your consent',
        icon: Undo2,
        paragraphs: [
            'Come back to this page at any time and choose “Withdraw consent and delete my face data”. Your facial embeddings and your match results are deleted straight away, and you no longer appear in anyone’s matches.',
            'Your uploaded photos stay in your private storage, unanalysed, until you delete them on the “My photos” page. Your account and profile stay open.',
        ],
    },
    {
        id: 'delete',
        title: 'How to delete all of your data',
        icon: Trash2,
        paragraphs: [
            'Deleting your account removes everything: your profile, photos, facial embeddings, match results and conversations. Payment records are kept without a link to your account where accounting rules require it.',
        ],
    },
];
</script>

<template>
    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4 md:p-6">
        <Head title="Consent & data" />

        <PageHeader
            title="Biometric consent"
            :description="
                isGranted
                    ? 'Face matching is switched on. You can switch it off and delete your face data at any time.'
                    : 'Face matching is switched off. Nothing about your face is analysed unless you agree below.'
            "
        >
            <template #actions>
                <StatusBadge
                    :status="isGranted ? 'active' : 'revoked'"
                    :label="isGranted ? 'Consent given' : 'No consent'"
                    data-test="consent-status"
                />
            </template>
        </PageHeader>

        <!-- Confirmation of an earlier withdrawal -->
        <Alert
            v-if="!isGranted && withdrawnAt"
            data-test="consent-withdrawn-notice"
        >
            <CircleCheck aria-hidden="true" />
            <AlertTitle>Your consent was withdrawn</AlertTitle>
            <AlertDescription>
                <p>
                    You withdrew your consent on {{ withdrawnAt }}.
                    <template v-if="deletedAt">
                        Your facial embeddings and match results were deleted on
                        {{ deletedAt }}.
                    </template>
                    <template v-else>
                        Face matching is switched off for your account.
                    </template>
                </p>
                <p v-if="has_photos">
                    Your uploaded photos are still stored privately and are not
                    being analysed. You can delete them on the
                    <Link
                        :href="photosIndex()"
                        class="font-medium text-foreground underline underline-offset-4"
                        >My photos</Link
                    >
                    page.
                </p>
            </AlertDescription>
        </Alert>

        <!-- Current consent -->
        <section
            v-if="isGranted"
            class="rounded-xl border bg-card p-6 text-card-foreground"
            aria-labelledby="current-consent"
        >
            <h2 id="current-consent" class="text-lg font-medium">
                Your consent
            </h2>
            <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-muted-foreground">Given on</dt>
                    <dd class="mt-1 font-medium" data-test="consent-granted-at">
                        {{ grantedAt ?? 'Unknown' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Notice version</dt>
                    <dd
                        class="mt-1 font-medium"
                        data-test="consent-policy-version"
                    >
                        {{ consent.policy_version ?? 'Unknown' }}
                    </dd>
                </div>
            </dl>

            <Alert
                v-if="isOutdated"
                class="mt-5 border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-400/40 dark:bg-amber-500/10 dark:text-amber-100"
                data-test="consent-outdated-notice"
            >
                <TriangleAlert aria-hidden="true" />
                <AlertTitle>The consent notice has been updated</AlertTitle>
                <AlertDescription class="text-amber-900 dark:text-amber-100/90">
                    You agreed to version {{ consent.policy_version }}. The
                    current version is {{ consent.current_policy_version }}.
                    Please read the notice below and confirm again, or withdraw
                    your consent.
                </AlertDescription>
            </Alert>
        </section>

        <!-- The notice -->
        <section
            class="rounded-xl border bg-card text-card-foreground"
            aria-labelledby="notice-heading"
        >
            <div class="border-b p-6">
                <h2 id="notice-heading" class="text-lg font-medium">
                    {{
                        showConsentForm
                            ? 'Please read this before you decide'
                            : 'What you agreed to'
                    }}
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Notice version {{ consent.current_policy_version }}. The
                    full details are in our
                    <a
                        :href="privacyPolicy.url()"
                        target="_blank"
                        rel="noopener"
                        class="font-medium text-foreground underline underline-offset-4"
                        >privacy policy<span class="sr-only">
                            (opens in a new tab)</span
                        ></a
                    >.
                </p>
            </div>

            <ol class="divide-y">
                <li
                    v-for="section in notice"
                    :key="section.id"
                    class="flex gap-4 p-6"
                >
                    <span
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted"
                        aria-hidden="true"
                    >
                        <component :is="section.icon" class="size-4.5" />
                    </span>
                    <div class="min-w-0 space-y-2">
                        <h3 class="font-medium">{{ section.title }}</h3>
                        <p
                            v-for="(paragraph, index) in section.paragraphs"
                            :key="index"
                            class="text-sm text-muted-foreground"
                        >
                            {{ paragraph }}
                        </p>
                        <p
                            v-if="section.id === 'visible'"
                            class="text-sm text-muted-foreground"
                        >
                            You can change what is visible in your
                            <Link
                                :href="editPrivacy()"
                                class="font-medium text-foreground underline underline-offset-4"
                                >privacy settings</Link
                            >.
                        </p>
                        <p
                            v-if="section.id === 'delete'"
                            class="text-sm text-muted-foreground"
                        >
                            You can delete your account from your
                            <Link
                                :href="editProfile()"
                                class="font-medium text-foreground underline underline-offset-4"
                                >profile settings</Link
                            >.
                        </p>
                    </div>
                </li>
            </ol>
        </section>

        <!-- Give (or renew) consent -->
        <form
            v-if="showConsentForm"
            class="flex flex-col gap-5 rounded-xl border-2 border-primary/40 bg-card p-6 text-card-foreground"
            aria-labelledby="decision-heading"
            @submit.prevent="grant"
        >
            <div class="space-y-1">
                <h2 id="decision-heading" class="text-lg font-medium">
                    {{
                        isOutdated
                            ? 'Confirm your consent again'
                            : 'Your decision'
                    }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    This is optional. If you do not agree, your account stays
                    open but your photos are not analysed and you will not have
                    matches.
                </p>
            </div>

            <div class="flex items-start gap-3">
                <Checkbox
                    id="accepted"
                    name="accepted"
                    class="mt-0.5"
                    :model-value="form.accepted"
                    :aria-invalid="form.errors.accepted ? true : undefined"
                    aria-describedby="accepted-error"
                    data-test="consent-checkbox"
                    @update:model-value="
                        (value) => (form.accepted = value === true)
                    "
                />
                <Label for="accepted" class="block leading-snug font-normal">
                    <span class="font-medium"
                        >I explicitly consent to FaceMatch analysing the photos
                        I upload of myself</span
                    >
                    to create facial embeddings (biometric data), and to
                    comparing them with those of other consenting members in
                    order to show us to each other as lookalikes, as described
                    above. I understand that I can withdraw this consent at any
                    time and that my face data will then be deleted immediately.
                </Label>
            </div>
            <InputError id="accepted-error" :message="form.errors.accepted" />

            <p
                v-if="has_photos && !isGranted"
                class="flex items-start gap-2 text-sm text-muted-foreground"
            >
                <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                You already have photos in your account. They will be analysed
                once you agree.
            </p>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <Button
                    type="submit"
                    :disabled="!form.accepted || form.processing"
                    data-test="grant-consent-button"
                >
                    <Spinner v-if="form.processing" />
                    {{
                        isOutdated
                            ? 'Confirm consent'
                            : 'I agree, switch on face matching'
                    }}
                </Button>
                <p v-if="!form.accepted" class="text-sm text-muted-foreground">
                    Tick the box above to continue.
                </p>
            </div>
        </form>

        <!-- Withdraw -->
        <section
            v-if="isGranted"
            class="space-y-4 rounded-xl border border-red-200 bg-red-50 p-6 dark:border-red-200/10 dark:bg-red-700/10"
            aria-labelledby="withdraw-heading"
        >
            <div class="space-y-1">
                <h2
                    id="withdraw-heading"
                    class="flex items-center gap-2 text-lg font-medium text-red-700 dark:text-red-100"
                >
                    <ShieldOff class="size-5" aria-hidden="true" />
                    Withdraw consent
                </h2>
                <p class="text-sm text-red-700 dark:text-red-100/90">
                    This immediately deletes your facial embeddings and your
                    match results and removes you from everyone’s matches. Your
                    account, profile, uploaded photos, unlocked profiles and
                    conversations are kept.
                </p>
            </div>
            <Button
                type="button"
                variant="destructive"
                :disabled="isWithdrawing"
                data-test="withdraw-consent-button"
                @click="withdrawDialogOpen = true"
            >
                <Spinner v-if="isWithdrawing" />
                Withdraw consent and delete my face data
            </Button>
        </section>

        <p class="text-sm text-muted-foreground">
            Want everything gone, not just your face data? You can
            <Link
                :href="editProfile()"
                class="font-medium text-foreground underline underline-offset-4"
                >delete your account</Link
            >
            from your profile settings.
        </p>

        <ConfirmDialog
            v-model:open="withdrawDialogOpen"
            title="Withdraw consent and delete your face data?"
            description="Your facial embeddings and all of your match results will be deleted immediately, and you will no longer appear in anyone’s matches. This cannot be undone. If you consent again later, your photos will be analysed from scratch."
            confirm-label="Withdraw and delete"
            destructive
            @confirm="withdraw"
        />
    </div>
</template>
