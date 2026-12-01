<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Check, CircleAlert } from '@lucide/vue';
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import AboutFields from '@/components/profile/AboutFields.vue';
import ContactFields from '@/components/profile/ContactFields.vue';
import DetailsFields from '@/components/profile/DetailsFields.vue';
import ProfileReview from '@/components/profile/ProfileReview.vue';
import VisibilityFields from '@/components/profile/VisibilityFields.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import {
    firstStepWithError,
    provideDiscoveryProfileForm,
    stepHasError,
} from '@/composables/useDiscoveryProfileForm';
import { setup, update } from '@/routes/discovery-profile';
import type { DiscoveryProfilePageProps } from '@/types/account';

const props = defineProps<DiscoveryProfilePageProps>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Set up your profile',
                href: setup(),
            },
        ],
    },
});

const form = provideDiscoveryProfileForm(props.profile, props.options);

type WizardStep = {
    title: string;
    description: string;
};

const steps: WizardStep[] = [
    {
        title: 'About you',
        description: 'The basics other members may see, if you allow it.',
    },
    {
        title: 'Details & interests',
        description: 'Optional details that help matches get to know you.',
    },
    {
        title: 'Contact & visibility',
        description:
            'How people can reach you, and exactly who can see each detail.',
    },
    {
        title: 'Review',
        description: 'Check everything before you save your profile.',
    },
];

const REVIEW_STEP = steps.length - 1;

const currentStep = ref(0);
/** The furthest step the member has reached; earlier steps stay clickable. */
const furthestStep = ref(0);
const heading = useTemplateRef<HTMLHeadingElement>('heading');

const isReview = computed(() => currentStep.value === REVIEW_STEP);
const errorCount = computed(() => Object.keys(form.errors).length);

async function goTo(step: number): Promise<void> {
    currentStep.value = Math.min(Math.max(step, 0), REVIEW_STEP);
    furthestStep.value = Math.max(furthestStep.value, currentStep.value);

    // Move focus to the step heading so keyboard and screen-reader users
    // land at the top of the new step.
    await nextTick();
    heading.value?.focus();
}

function canVisit(step: number): boolean {
    return step <= furthestStep.value;
}

function save(): void {
    form.submit(update(), {
        preserveScroll: true,
        onError: (errors) => {
            // Show the first step that contains a server validation error.
            void goTo(firstStepWithError(errors) ?? REVIEW_STEP);
        },
    });
}

/**
 * The form's native validation (required, pattern, min/max) has already
 * passed for the visible step when this runs.
 */
function onSubmit(): void {
    if (isReview.value) {
        save();

        return;
    }

    void goTo(currentStep.value + 1);
}
</script>

<template>
    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4 md:p-6">
        <Head title="Set up your profile" />

        <PageHeader
            title="Set up your discovery profile"
            description="This is what other members can learn about you. Nothing is shown to anyone until you finish, and you can change every answer later."
        />

        <!-- Step indicator -->
        <nav aria-label="Profile setup progress">
            <ol class="grid grid-cols-4 gap-2">
                <li v-for="(step, index) in steps" :key="step.title">
                    <button
                        type="button"
                        class="group flex w-full flex-col gap-2 rounded-md text-left outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed"
                        :disabled="!canVisit(index) || form.processing"
                        :aria-current="
                            index === currentStep ? 'step' : undefined
                        "
                        :data-test="`wizard-step-${index + 1}`"
                        @click="goTo(index)"
                    >
                        <span
                            class="h-1.5 w-full rounded-full transition-colors"
                            :class="
                                stepHasError(form.errors, index)
                                    ? 'bg-destructive'
                                    : index <= currentStep
                                      ? 'bg-primary'
                                      : 'bg-muted'
                            "
                            aria-hidden="true"
                        />
                        <span class="flex items-center gap-1.5">
                            <span
                                class="flex size-5 shrink-0 items-center justify-center rounded-full text-xs font-medium tabular-nums"
                                :class="
                                    stepHasError(form.errors, index)
                                        ? 'bg-destructive text-white'
                                        : index <= currentStep
                                          ? 'bg-primary text-primary-foreground'
                                          : 'bg-muted text-muted-foreground'
                                "
                                aria-hidden="true"
                            >
                                <CircleAlert
                                    v-if="stepHasError(form.errors, index)"
                                    class="size-3"
                                />
                                <Check
                                    v-else-if="index < currentStep"
                                    class="size-3"
                                />
                                <template v-else>{{ index + 1 }}</template>
                            </span>
                            <span
                                class="hidden truncate text-sm sm:inline"
                                :class="
                                    index === currentStep
                                        ? 'font-medium text-foreground'
                                        : 'text-muted-foreground'
                                "
                            >
                                {{ step.title }}
                            </span>
                            <span class="sr-only">
                                <span class="sm:hidden">{{ step.title }}</span>
                                <template
                                    v-if="stepHasError(form.errors, index)"
                                >
                                    (needs attention)
                                </template>
                                <template v-else-if="index < currentStep">
                                    (completed)
                                </template>
                            </span>
                        </span>
                    </button>
                </li>
            </ol>
        </nav>

        <form
            class="flex flex-col gap-6 rounded-xl border bg-card p-5 text-card-foreground sm:p-6"
            @submit.prevent="onSubmit"
        >
            <header class="space-y-1">
                <p class="text-sm text-muted-foreground tabular-nums">
                    Step {{ currentStep + 1 }} of {{ steps.length }}
                </p>
                <h2
                    ref="heading"
                    tabindex="-1"
                    class="text-lg font-medium outline-none"
                >
                    {{ steps[currentStep].title }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ steps[currentStep].description }}
                </p>
            </header>

            <Alert v-if="errorCount > 0" variant="destructive">
                <CircleAlert aria-hidden="true" />
                <AlertTitle>Some answers need another look</AlertTitle>
                <AlertDescription>
                    Please fix the highlighted
                    {{ errorCount === 1 ? 'field' : 'fields' }} and save again.
                </AlertDescription>
            </Alert>

            <AboutFields v-if="currentStep === 0" />

            <DetailsFields v-else-if="currentStep === 1" />

            <div v-else-if="currentStep === 2" class="grid gap-6">
                <ContactFields />
                <Separator />
                <VisibilityFields
                    v-model:photo-visibility="form.photo_visibility"
                    v-model:field-visibility="form.field_visibility"
                    :visibility-fields="options.visibility_fields"
                    :field-visibility-options="options.field_visibility_options"
                    :photo-visibility-options="options.photo_visibility_options"
                    :errors="form.errors"
                />
            </div>

            <ProfileReview v-else @edit="goTo" />

            <div
                class="flex flex-col-reverse gap-3 border-t pt-5 sm:flex-row sm:items-center sm:justify-between"
            >
                <Button
                    v-if="currentStep > 0"
                    type="button"
                    variant="outline"
                    :disabled="form.processing"
                    data-test="wizard-back-button"
                    @click="goTo(currentStep - 1)"
                >
                    <ArrowLeft aria-hidden="true" />
                    Back
                </Button>
                <span v-else aria-hidden="true" />

                <Button
                    type="submit"
                    :disabled="form.processing"
                    :data-test="
                        isReview ? 'wizard-save-button' : 'wizard-next-button'
                    "
                >
                    <template v-if="isReview">
                        <Spinner v-if="form.processing" />
                        Save profile and continue
                    </template>
                    <template v-else>
                        Continue
                        <ArrowRight aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </form>

        <p class="text-center text-sm text-muted-foreground">
            Next, you will be asked whether you consent to face matching. No
            photo is analysed before that.
        </p>
    </div>
</template>
