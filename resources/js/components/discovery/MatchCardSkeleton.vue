<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';
</script>

<template>
    <div
        class="flex h-full flex-col overflow-hidden rounded-2xl border bg-card shadow-xs"
        aria-hidden="true"
    >
        <Skeleton class="aspect-[4/5] w-full rounded-none" />
        <div class="flex flex-1 flex-col gap-4 p-4">
            <div class="space-y-2">
                <Skeleton class="h-5 w-2/3" />
                <Skeleton class="h-4 w-1/2" />
            </div>
            <div class="space-y-1.5">
                <Skeleton class="h-3 w-full" />
                <Skeleton class="h-1.5 w-full" />
            </div>
            <div class="mt-auto space-y-3">
                <Skeleton class="h-4 w-1/3" />
                <Skeleton class="h-9 w-full" />
            </div>
        </div>
    </div>
</template>
