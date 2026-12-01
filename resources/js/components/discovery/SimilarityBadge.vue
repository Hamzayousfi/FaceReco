<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';
import { cn } from '@/lib/utils';
import type { Similarity, SimilarityLevel } from '@/types/discovery';

type Props = {
    similarity: Similarity;
    class?: HTMLAttributes['class'];
};

const props = defineProps<Props>();

// Similarity is deliberately qualitative: a level, never a score.
const styles: Record<SimilarityLevel, { badge: string; bars: number }> = {
    very_similar: {
        badge: 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-700 dark:bg-emerald-950 dark:text-emerald-100',
        bars: 3,
    },
    similar: {
        badge: 'border-sky-300 bg-sky-50 text-sky-900 dark:border-sky-700 dark:bg-sky-950 dark:text-sky-100',
        bars: 2,
    },
    moderate: {
        badge: 'border-neutral-300 bg-neutral-50 text-neutral-800 dark:border-neutral-600 dark:bg-neutral-900 dark:text-neutral-100',
        bars: 1,
    },
};

const style = computed(() => styles[props.similarity.level] ?? styles.moderate);
</script>

<template>
    <span
        :data-level="similarity.level"
        :class="
            cn(
                'inline-flex w-fit shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs leading-none font-medium whitespace-nowrap shadow-xs',
                style.badge,
                props.class,
            )
        "
    >
        <span class="flex items-end gap-0.5" aria-hidden="true">
            <span
                v-for="bar in 3"
                :key="bar"
                class="w-[3px] rounded-full bg-current"
                :class="[
                    bar === 1 ? 'h-1.5' : bar === 2 ? 'h-2.5' : 'h-3.5',
                    bar <= style.bars ? 'opacity-100' : 'opacity-25',
                ]"
            />
        </span>
        {{ similarity.label }}
    </span>
</template>
