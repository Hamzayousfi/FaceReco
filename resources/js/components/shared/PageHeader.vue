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
    <header
        :class="
            cn(
                'flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between',
                props.class,
            )
        "
    >
        <div class="min-w-0 space-y-1">
            <h1 class="text-2xl font-semibold tracking-tight text-balance">
                {{ title }}
            </h1>
            <p
                v-if="description || $slots.description"
                class="max-w-2xl text-sm text-muted-foreground"
            >
                <slot name="description">{{ description }}</slot>
            </p>
        </div>
        <div
            v-if="$slots.actions"
            class="flex shrink-0 flex-wrap items-center gap-2"
        >
            <slot name="actions" />
        </div>
    </header>
</template>
