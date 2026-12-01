<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

type Props = {
    title: string;
    description?: string;
    class?: HTMLAttributes['class'];
};

const props = defineProps<Props>();
</script>

<template>
    <div
        :class="
            cn(
                'flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed px-6 py-12 text-center',
                props.class,
            )
        "
    >
        <div
            v-if="$slots.icon"
            class="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground [&_svg]:size-6"
            aria-hidden="true"
        >
            <slot name="icon" />
        </div>
        <div class="space-y-1">
            <h3 class="text-base font-medium">{{ title }}</h3>
            <p
                v-if="description || $slots.default"
                class="mx-auto max-w-md text-sm text-balance text-muted-foreground"
            >
                <slot>{{ description }}</slot>
            </p>
        </div>
        <div
            v-if="$slots.action"
            class="mt-2 flex flex-wrap items-center justify-center gap-2"
        >
            <slot name="action" />
        </div>
    </div>
</template>
