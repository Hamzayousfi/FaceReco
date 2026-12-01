<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <!-- FaceMatch mark: two overlapping profiles with the shared area filled. -->
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        aria-hidden="true"
        :class="className"
        v-bind="$attrs"
    >
        <circle
            cx="15"
            cy="20"
            r="10.5"
            fill="none"
            stroke="currentColor"
            stroke-width="3"
        />
        <circle
            cx="25"
            cy="20"
            r="10.5"
            fill="none"
            stroke="currentColor"
            stroke-width="3"
        />
        <path
            fill="currentColor"
            d="M20 10.77a10.5 10.5 0 0 1 0 18.46a10.5 10.5 0 0 1 0-18.46Z"
        />
    </svg>
</template>
