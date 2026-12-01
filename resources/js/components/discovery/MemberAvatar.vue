<script setup lang="ts">
import { UserRound } from '@lucide/vue';
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';
import { isPlaceholderLabel } from '@/components/discovery/format';
import { getInitials } from '@/composables/useInitials';
import { cn } from '@/lib/utils';

type Props = {
    /** How the member appears to the viewer; initials are shown only for a shared name. */
    label: string;
    class?: HTMLAttributes['class'];
};

const props = defineProps<Props>();

const initials = computed(() =>
    isPlaceholderLabel(props.label) ? '' : getInitials(props.label),
);
</script>

<template>
    <span
        :class="
            cn(
                'flex size-10 shrink-0 items-center justify-center rounded-full bg-muted text-sm font-medium text-muted-foreground select-none',
                props.class,
            )
        "
        aria-hidden="true"
    >
        <template v-if="initials">{{ initials }}</template>
        <UserRound v-else class="size-[45%]" />
    </span>
</template>
