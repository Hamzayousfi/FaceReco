<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

/**
 * A styled native <select>. Used for long lists (countries) where the
 * browser's own type-ahead search and mobile picker work best.
 */
type Props = {
    class?: HTMLAttributes['class'];
};

defineOptions({
    inheritAttrs: false,
});

const props = defineProps<Props>();

const value = defineModel<string>({ required: true });
</script>

<template>
    <div class="relative">
        <select
            v-model="value"
            v-bind="$attrs"
            :class="
                cn(
                    'h-9 w-full min-w-0 appearance-none rounded-md border border-input bg-transparent py-1 pr-9 pl-3 text-base shadow-xs transition-[color,box-shadow] outline-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm dark:bg-input/30 dark:scheme-dark',
                    'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                    'aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40',
                    value === '' && 'text-muted-foreground',
                    props.class,
                )
            "
        >
            <slot />
        </select>
        <ChevronDown
            class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground"
            aria-hidden="true"
        />
    </div>
</template>
