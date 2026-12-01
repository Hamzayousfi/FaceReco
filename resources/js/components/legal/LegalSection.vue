<script setup lang="ts">
type Props = {
    id: string;
    number: number;
    title: string;
};

defineProps<Props>();
</script>

<template>
    <section :aria-labelledby="`${id}-heading`" :id="id" class="scroll-mt-6">
        <h2 :id="`${id}-heading`" class="text-xl font-semibold tracking-tight">
            {{ number }}. {{ title }}
        </h2>
        <div
            class="mt-3 grid gap-3 text-[0.95rem] leading-relaxed text-foreground/90 [&_a]:font-medium [&_a]:text-foreground [&_a]:underline [&_a]:underline-offset-4 [&_li]:pl-1 [&_strong]:font-medium [&_strong]:text-foreground [&_ul]:grid [&_ul]:list-disc [&_ul]:gap-2 [&_ul]:pl-5"
        >
            <slot />
        </div>
    </section>
</template>
