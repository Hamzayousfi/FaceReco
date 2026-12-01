<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import FormField from '@/components/profile/FormField.vue';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    FieldVisibility,
    FieldVisibilityMap,
    PhotoVisibility,
    SelectOption,
    VisibilityFieldOption,
} from '@/types/account';

/**
 * Photo visibility plus one visibility choice per profile field. Shared by
 * the profile wizard, the discovery-profile settings and the privacy page.
 */
type Props = {
    visibilityFields: VisibilityFieldOption[];
    fieldVisibilityOptions: SelectOption[];
    photoVisibilityOptions: SelectOption[];
    /** Validation errors keyed exactly as the server reports them. */
    errors: Partial<Record<string, string>>;
    /** Prefix for element ids when the component is used twice on a page. */
    idPrefix?: string;
};

const props = withDefaults(defineProps<Props>(), {
    idPrefix: 'visibility',
});

const photoVisibility = defineModel<PhotoVisibility>('photoVisibility', {
    required: true,
});

const fieldVisibility = defineModel<FieldVisibilityMap>('fieldVisibility', {
    required: true,
});

function isPhotoVisibility(value: unknown): value is PhotoVisibility {
    return props.photoVisibilityOptions.some(
        (option) => option.value === value,
    );
}

function isFieldVisibility(value: unknown): value is FieldVisibility {
    return props.fieldVisibilityOptions.some(
        (option) => option.value === value,
    );
}

function onPhotoVisibilityChange(value: unknown): void {
    if (isPhotoVisibility(value)) {
        photoVisibility.value = value;
    }
}

function onFieldVisibilityChange(key: string, value: unknown): void {
    if (isFieldVisibility(value)) {
        fieldVisibility.value = { ...fieldVisibility.value, [key]: value };
    }
}
</script>

<template>
    <div class="grid gap-6">
        <FormField
            :id="`${idPrefix}-photo`"
            label="Who can see your matching photo"
            hint="Your photo is only ever shown to members you match with, never publicly."
            :error="errors.photo_visibility"
            v-slot="{ describedBy, invalid }"
        >
            <Select
                :model-value="photoVisibility"
                name="photo_visibility"
                @update:model-value="onPhotoVisibilityChange"
            >
                <SelectTrigger
                    :id="`${idPrefix}-photo`"
                    class="w-full"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                >
                    <SelectValue placeholder="Choose who can see your photo" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="option in photoVisibilityOptions"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </FormField>

        <fieldset class="grid gap-3">
            <legend class="text-sm leading-none font-medium">
                Who can see each detail
            </legend>
            <p class="text-sm text-muted-foreground">
                Choose, for each detail, whether your matches see it for free,
                only after they unlock your profile, or never.
            </p>

            <ul class="divide-y rounded-lg border">
                <li
                    v-for="field in visibilityFields"
                    :key="field.key"
                    class="grid gap-2 p-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,15rem)] sm:items-center sm:gap-4"
                >
                    <Label
                        :for="`${idPrefix}-field-${field.key}`"
                        class="leading-snug"
                    >
                        {{ field.label }}
                    </Label>
                    <div class="grid gap-1">
                        <Select
                            :model-value="fieldVisibility[field.key]"
                            :name="`field_visibility[${field.key}]`"
                            @update:model-value="
                                (value) =>
                                    onFieldVisibilityChange(field.key, value)
                            "
                        >
                            <SelectTrigger
                                :id="`${idPrefix}-field-${field.key}`"
                                class="w-full"
                                :aria-invalid="
                                    errors[`field_visibility.${field.key}`]
                                        ? true
                                        : undefined
                                "
                            >
                                <SelectValue placeholder="Choose visibility" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in fieldVisibilityOptions"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError
                            :message="errors[`field_visibility.${field.key}`]"
                        />
                    </div>
                </li>
            </ul>
            <InputError :message="errors.field_visibility" />
        </fieldset>
    </div>
</template>
