<script setup lang="ts">
/**
 * Bare page shell for the simulated payment provider. It deliberately shares
 * nothing with the FaceMatch app chrome: a hosted checkout is somebody else's
 * page, and this one must never be mistaken for a real one.
 */
</script>

<template>
    <div
        class="flex min-h-svh flex-col bg-neutral-100 font-mono text-neutral-900 dark:bg-neutral-950 dark:text-neutral-100"
    >
        <div
            class="bg-[repeating-linear-gradient(135deg,#f59e0b_0_14px,#171717_14px_28px)] py-1.5"
            aria-hidden="true"
        />
        <p
            class="bg-amber-400 px-4 py-2 text-center text-sm font-bold tracking-widest text-neutral-950 uppercase"
        >
            Test mode — simulated payment page — no real money
        </p>

        <main class="flex flex-1 items-center justify-center p-4">
            <slot />
        </main>

        <div
            class="bg-[repeating-linear-gradient(135deg,#f59e0b_0_14px,#171717_14px_28px)] py-1.5"
            aria-hidden="true"
        />
    </div>
</template>
