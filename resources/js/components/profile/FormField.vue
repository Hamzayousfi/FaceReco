<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';

type Props = {
    /** The id of the control inside the default slot. */
    id: string;
    label: string;
    hint?: string;
    error?: string;
    optional?: boolean;
};

defineProps<Props>();
</script>

<template>
    <div class="grid gap-2">
        <Label :for="id">
            {{ label }}
            <span
                v-if="optional"
                class="text-xs font-normal text-muted-foreground"
                >(optional)</span
            >
        </Label>
        <slot
            :described-by="
                [
                    hint || $slots.hint ? `${id}-hint` : null,
                    error ? `${id}-error` : null,
                ]
                    .filter(Boolean)
                    .join(' ') || undefined
            "
            :invalid="error ? true : undefined"
        />
        <p
            v-if="hint || $slots.hint"
            :id="`${id}-hint`"
            class="text-sm text-muted-foreground"
        >
            <slot name="hint">{{ hint }}</slot>
        </p>
        <InputError :id="`${id}-error`" :message="error" />
    </div>
</template>
