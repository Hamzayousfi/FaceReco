<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import { ArrowRight } from '@lucide/vue';
import { computed } from 'vue';

type Props = {
    label: string;
    /** A count, or one line per entry (e.g. revenue per currency). */
    value: number | string[];
    hint?: string;
    icon?: LucideIcon;
    /** Draws attention when the value is above zero. */
    tone?: 'neutral' | 'attention';
    href?: NonNullable<InertiaLinkProps['href']>;
    linkLabel?: string;
};

const props = withDefaults(defineProps<Props>(), {
    hint: undefined,
    icon: undefined,
    tone: 'neutral',
    href: undefined,
    linkLabel: 'View',
});

const numberFormatter = new Intl.NumberFormat();

const lines = computed<string[]>(() => {
    if (Array.isArray(props.value)) {
        return props.value.length > 0 ? props.value : ['—'];
    }

    return [numberFormatter.format(props.value)];
});

const needsAttention = computed(
    () =>
        props.tone === 'attention' &&
        typeof props.value === 'number' &&
        props.value > 0,
);
</script>

<template>
    <div
        class="flex h-full flex-col gap-3 rounded-xl border bg-card p-4 shadow-xs"
    >
        <div class="flex items-start justify-between gap-3">
            <p class="text-sm font-medium text-muted-foreground">
                {{ label }}
            </p>
            <component
                :is="icon"
                v-if="icon"
                class="size-4 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
        </div>

        <div>
            <p
                v-for="line in lines"
                :key="line"
                class="font-semibold tracking-tight tabular-nums"
                :class="[
                    lines.length > 1 ? 'text-xl' : 'text-3xl',
                    needsAttention ? 'text-amber-700 dark:text-amber-300' : '',
                ]"
            >
                {{ line }}
            </p>
        </div>

        <p v-if="hint" class="text-xs text-muted-foreground">{{ hint }}</p>

        <Link
            v-if="href"
            :href="href"
            class="mt-auto inline-flex w-fit items-center gap-1 rounded-sm text-sm font-medium underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
        >
            {{ linkLabel }}
            <ArrowRight class="size-3.5" aria-hidden="true" />
        </Link>
    </div>
</template>
