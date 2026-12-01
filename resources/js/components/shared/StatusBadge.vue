<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

type Tone = 'neutral' | 'info' | 'success' | 'warning' | 'danger';

type Props = {
    status: string;
    label?: string;
    class?: HTMLAttributes['class'];
};

const props = defineProps<Props>();

const tones: Record<string, Tone> = {
    pending: 'warning',
    processing: 'info',
    processed: 'success',
    rejected: 'danger',
    failed: 'danger',
    succeeded: 'success',
    refunded: 'neutral',
    active: 'success',
    suspended: 'danger',
    open: 'warning',
    reviewing: 'info',
    resolved: 'success',
    dismissed: 'neutral',
    revoked: 'neutral',
};

// Text/background pairs chosen to keep at least 4.5:1 contrast in both themes.
const toneClasses: Record<Tone, string> = {
    neutral:
        'border-neutral-300 bg-neutral-100 text-neutral-800 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-200',
    info: 'border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-400/30 dark:bg-blue-500/15 dark:text-blue-200',
    success:
        'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-400/30 dark:bg-emerald-500/15 dark:text-emerald-200',
    warning:
        'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-400/30 dark:bg-amber-500/15 dark:text-amber-200',
    danger: 'border-red-200 bg-red-50 text-red-800 dark:border-red-400/30 dark:bg-red-500/15 dark:text-red-200',
};

const tone = computed<Tone>(() => tones[props.status] ?? 'neutral');

const text = computed(() => {
    if (props.label) {
        return props.label;
    }

    const words = props.status.replace(/[_-]+/g, ' ').trim();

    return words.charAt(0).toUpperCase() + words.slice(1);
});
</script>

<template>
    <Badge
        variant="outline"
        :data-status="status"
        :class="cn(toneClasses[tone], props.class)"
    >
        <span class="size-1.5 rounded-full bg-current" aria-hidden="true" />
        {{ text }}
    </Badge>
</template>
