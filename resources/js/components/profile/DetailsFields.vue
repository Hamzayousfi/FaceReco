<script setup lang="ts">
import { computed } from 'vue';
import FormField from '@/components/profile/FormField.vue';
import TagInput from '@/components/profile/TagInput.vue';
import { Textarea } from '@/components/ui/textarea';
import {
    BIO_MAX_LENGTH,
    INTERESTS_LIMIT,
    LANGUAGES_LIMIT,
    TAG_MAX_LENGTH,
    firstErrorFor,
    useDiscoveryProfileFormContext,
} from '@/composables/useDiscoveryProfileForm';

const { form } = useDiscoveryProfileFormContext();

const bioLength = computed(() => form.bio.length);
const interestsError = computed(() => firstErrorFor(form.errors, 'interests'));
const languagesError = computed(() => firstErrorFor(form.errors, 'languages'));
</script>

<template>
    <div class="grid gap-6">
        <FormField
            id="bio"
            label="About you"
            hint="A few sentences other members can read if you allow it."
            optional
            :error="form.errors.bio"
            v-slot="{ describedBy, invalid }"
        >
            <Textarea
                id="bio"
                v-model="form.bio"
                name="bio"
                rows="4"
                class="min-h-28"
                :maxlength="BIO_MAX_LENGTH"
                :aria-invalid="invalid"
                :aria-describedby="
                    [describedBy, 'bio-count'].filter(Boolean).join(' ')
                "
            />
        </FormField>
        <p
            id="bio-count"
            class="-mt-4 text-right text-xs text-muted-foreground tabular-nums"
            :class="{
                'font-medium text-foreground': bioLength >= BIO_MAX_LENGTH - 20,
            }"
        >
            {{ bioLength }} / {{ BIO_MAX_LENGTH }}
            <span class="sr-only">characters used</span>
        </p>

        <FormField
            id="interests"
            label="Interests"
            optional
            :error="interestsError"
            v-slot="{ describedBy, invalid }"
        >
            <TagInput
                id="interests"
                v-model="form.interests"
                :max="INTERESTS_LIMIT"
                :max-length="TAG_MAX_LENGTH"
                item-label="interest"
                placeholder="e.g. hiking, photography"
                :invalid="invalid"
                :described-by="describedBy"
            />
        </FormField>

        <FormField
            id="languages"
            label="Languages"
            optional
            :error="languagesError"
            v-slot="{ describedBy, invalid }"
        >
            <TagInput
                id="languages"
                v-model="form.languages"
                :max="LANGUAGES_LIMIT"
                :max-length="TAG_MAX_LENGTH"
                item-label="language"
                placeholder="e.g. English, Spanish"
                :invalid="invalid"
                :described-by="describedBy"
            />
        </FormField>
    </div>
</template>
