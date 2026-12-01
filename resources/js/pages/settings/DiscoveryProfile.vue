<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CircleAlert } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import AboutFields from '@/components/profile/AboutFields.vue';
import ContactFields from '@/components/profile/ContactFields.vue';
import DetailsFields from '@/components/profile/DetailsFields.vue';
import VisibilityFields from '@/components/profile/VisibilityFields.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { provideDiscoveryProfileForm } from '@/composables/useDiscoveryProfileForm';
import { edit, update } from '@/routes/discovery-profile';
import type { DiscoveryProfilePageProps } from '@/types/account';

const props = defineProps<DiscoveryProfilePageProps>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Discovery profile',
                href: edit(),
            },
        ],
    },
});

const form = provideDiscoveryProfileForm(props.profile, props.options);

const errorCount = computed(() => Object.keys(form.errors).length);

function save(): void {
    form.submit(update(), {
        preserveScroll: true,
    });
}
</script>

<template>
    <div class="flex flex-col space-y-6">
        <Head title="Discovery profile" />

        <h1 class="sr-only">Discovery profile settings</h1>

        <Heading
            variant="small"
            title="Discovery profile"
            description="What other members can learn about you. You decide who sees each detail."
        />

        <form class="space-y-8" @submit.prevent="save">
            <Alert v-if="errorCount > 0" variant="destructive">
                <CircleAlert aria-hidden="true" />
                <AlertTitle>Your profile was not saved</AlertTitle>
                <AlertDescription>
                    Please fix the highlighted
                    {{ errorCount === 1 ? 'field' : 'fields' }} and save again.
                </AlertDescription>
            </Alert>

            <section class="space-y-6" aria-labelledby="profile-about">
                <h3 id="profile-about" class="text-sm font-medium">
                    About you
                </h3>
                <AboutFields />
            </section>

            <Separator />

            <section class="space-y-6" aria-labelledby="profile-details">
                <h3 id="profile-details" class="text-sm font-medium">
                    Details &amp; interests
                </h3>
                <DetailsFields />
            </section>

            <Separator />

            <section class="space-y-6" aria-labelledby="profile-contact">
                <h3 id="profile-contact" class="text-sm font-medium">
                    Contact
                </h3>
                <ContactFields />
            </section>

            <Separator />

            <section class="space-y-6" aria-labelledby="profile-visibility">
                <h3 id="profile-visibility" class="text-sm font-medium">
                    Visibility
                </h3>
                <VisibilityFields
                    v-model:photo-visibility="form.photo_visibility"
                    v-model:field-visibility="form.field_visibility"
                    :visibility-fields="options.visibility_fields"
                    :field-visibility-options="options.field_visibility_options"
                    :photo-visibility-options="options.photo_visibility_options"
                    :errors="form.errors"
                />
            </section>

            <div class="flex items-center gap-4">
                <Button
                    type="submit"
                    :disabled="form.processing"
                    data-test="update-discovery-profile-button"
                >
                    <Spinner v-if="form.processing" />
                    Save
                </Button>
                <p
                    v-if="form.isDirty && !form.processing"
                    class="text-sm text-muted-foreground"
                >
                    You have unsaved changes.
                </p>
            </div>
        </form>
    </div>
</template>
