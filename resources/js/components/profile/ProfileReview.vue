<script setup lang="ts">
import { Pencil } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    contactMethodNeedsValue,
    stepHasError,
    useDiscoveryProfileFormContext,
} from '@/composables/useDiscoveryProfileForm';

/**
 * Read-only summary of the whole discovery profile, shown as the last step
 * of the setup wizard.
 */
const emit = defineEmits<{
    edit: [step: number];
}>();

const { form, options } = useDiscoveryProfileFormContext();

type ReviewRow = {
    label: string;
    value: string;
    /** Extra note, e.g. that the value is never shown to others. */
    note?: string;
};

type ReviewGroup = {
    step: number;
    title: string;
    rows: ReviewRow[];
};

const NOT_PROVIDED = 'Not provided';

function labelFor(
    list: ReadonlyArray<{ value: string; label: string }>,
    value: string | null | undefined,
): string {
    return list.find((option) => option.value === value)?.label ?? NOT_PROVIDED;
}

function formatDate(value: string): string {
    if (!value) {
        return NOT_PROVIDED;
    }

    const [year, month, day] = value.split('-').map(Number);
    const date = new Date(year, (month ?? 1) - 1, day ?? 1);

    return Number.isNaN(date.getTime())
        ? value
        : date.toLocaleDateString(undefined, {
              year: 'numeric',
              month: 'long',
              day: 'numeric',
          });
}

const groups = computed<ReviewGroup[]>(() => [
    {
        step: 0,
        title: 'About you',
        rows: [
            { label: 'Display name', value: form.display_name || NOT_PROVIDED },
            {
                label: 'Username',
                value: form.username ? `@${form.username}` : NOT_PROVIDED,
            },
            {
                label: 'Date of birth',
                value: formatDate(form.date_of_birth),
                note: 'Never shown to anyone. Only your age can be shown, if you allow it.',
            },
            { label: 'Gender', value: form.gender || NOT_PROVIDED },
            {
                label: 'Country',
                value:
                    options.countries.find(
                        (country) => country.code === form.country,
                    )?.name ?? NOT_PROVIDED,
            },
            { label: 'City', value: form.city || NOT_PROVIDED },
        ],
    },
    {
        step: 1,
        title: 'Details & interests',
        rows: [
            { label: 'About you', value: form.bio || NOT_PROVIDED },
            {
                label: 'Interests',
                value: form.interests.join(', ') || NOT_PROVIDED,
            },
            {
                label: 'Languages',
                value: form.languages.join(', ') || NOT_PROVIDED,
            },
        ],
    },
    {
        step: 2,
        title: 'Contact & visibility',
        rows: [
            {
                label: 'Contact method',
                value: labelFor(options.contact_methods, form.contact_method),
            },
            ...(contactMethodNeedsValue(form.contact_method)
                ? [
                      {
                          label: 'Contact details',
                          value: form.contact_value || NOT_PROVIDED,
                      },
                  ]
                : []),
            {
                label: 'In-app messages',
                value: form.accepts_messages ? 'Accepted' : 'Turned off',
            },
            {
                label: 'Matching photo',
                value: labelFor(
                    options.photo_visibility_options,
                    form.photo_visibility,
                ),
            },
            ...options.visibility_fields.map((field) => ({
                label: `${field.label} visibility`,
                value: labelFor(
                    options.field_visibility_options,
                    form.field_visibility[field.key],
                ),
            })),
        ],
    },
]);
</script>

<template>
    <div class="grid gap-6">
        <section
            v-for="group in groups"
            :key="group.step"
            class="rounded-lg border"
            :class="{
                'border-destructive': stepHasError(form.errors, group.step),
            }"
            :aria-labelledby="`review-group-${group.step}`"
        >
            <div
                class="flex items-center justify-between gap-3 border-b px-4 py-3"
            >
                <h3 :id="`review-group-${group.step}`" class="font-medium">
                    {{ group.title }}
                </h3>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    @click="emit('edit', group.step)"
                >
                    <Pencil aria-hidden="true" />
                    Edit
                    <span class="sr-only">{{ group.title }}</span>
                </Button>
            </div>
            <dl class="divide-y text-sm">
                <div
                    v-for="row in group.rows"
                    :key="row.label"
                    class="grid gap-1 px-4 py-3 sm:grid-cols-[11rem_minmax(0,1fr)] sm:gap-4"
                >
                    <dt class="text-muted-foreground">{{ row.label }}</dt>
                    <dd class="min-w-0 break-words whitespace-pre-line">
                        {{ row.value }}
                        <span
                            v-if="row.note"
                            class="mt-1 block text-xs text-muted-foreground"
                        >
                            {{ row.note }}
                        </span>
                    </dd>
                </div>
            </dl>
        </section>
    </div>
</template>
