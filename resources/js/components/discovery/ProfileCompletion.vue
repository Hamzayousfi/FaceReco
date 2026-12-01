<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';
import { Progress } from '@/components/ui/progress';
import { cn } from '@/lib/utils';

type Props = {
    value: number;
    class?: HTMLAttributes['class'];
};

const props = defineProps<Props>();

const percentage = computed(() =>
    Math.min(100, Math.max(0, Math.round(props.value))),
);
</script>

<template>
    <div :class="cn('space-y-1.5', props.class)">
        <div
            class="flex items-center justify-between gap-2 text-xs text-muted-foreground"
        >
            <span>Profile completeness</span>
            <span class="font-medium text-foreground tabular-nums">
                {{ percentage }}%
            </span>
        </div>
        <Progress
            :model-value="percentage"
            class="h-1.5"
            :aria-label="`Profile ${percentage}% complete`"
        />
    </div>
</template>
