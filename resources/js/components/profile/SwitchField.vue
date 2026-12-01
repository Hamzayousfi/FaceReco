<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';

type Props = {
    id: string;
    label: string;
    description?: string;
    error?: string;
    disabled?: boolean;
};

defineProps<Props>();

const checked = defineModel<boolean>({ required: true });
</script>

<template>
    <div class="grid gap-2">
        <div class="flex items-start justify-between gap-4">
            <div class="grid gap-1">
                <Label :for="id" class="leading-snug">{{ label }}</Label>
                <p
                    v-if="description || $slots.default"
                    :id="`${id}-description`"
                    class="text-sm text-muted-foreground"
                >
                    <slot>{{ description }}</slot>
                </p>
            </div>
            <Switch
                :id="id"
                v-model="checked"
                class="mt-0.5"
                :disabled="disabled"
                :aria-describedby="
                    description || $slots.default
                        ? `${id}-description`
                        : undefined
                "
            />
        </div>
        <InputError :message="error" />
    </div>
</template>
