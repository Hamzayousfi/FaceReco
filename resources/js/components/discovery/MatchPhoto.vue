<script setup lang="ts">
import { ImageOff, Lock, UserRound } from '@lucide/vue';
import type { HTMLAttributes } from 'vue';
import { computed, ref, watch } from 'vue';
import { cn } from '@/lib/utils';

type Props = {
    /** Short-lived signed URL, or null when the owner has not shared the photo. */
    url: string | null;
    alt?: string;
    /** Whether the viewer has unlocked this profile (changes the placeholder copy). */
    unlocked?: boolean;
    /** Load immediately instead of lazily (use for the main photo of a page). */
    eager?: boolean;
    /** Thumbnail-sized: the placeholder shows an icon only. */
    compact?: boolean;
    class?: HTMLAttributes['class'];
};

const props = withDefaults(defineProps<Props>(), {
    alt: 'Photo of your match',
    unlocked: false,
    eager: false,
    compact: false,
});

const failed = ref(false);

// A fresh signed URL deserves a fresh attempt.
watch(
    () => props.url,
    () => {
        failed.value = false;
    },
);

const showImage = computed(() => props.url !== null && !failed.value);

const placeholder = computed(() => {
    if (props.url !== null && failed.value) {
        return {
            icon: ImageOff,
            title: 'Photo unavailable',
            hint: 'Reload the page to try again.',
        };
    }

    if (props.unlocked) {
        return {
            icon: UserRound,
            title: 'No photo shared',
            hint: 'This person keeps their photo private.',
        };
    }

    return {
        icon: Lock,
        title: 'Photo locked',
        hint: 'Shown only if this person allows it.',
    };
});
</script>

<template>
    <div :class="cn('relative isolate overflow-hidden bg-muted', props.class)">
        <img
            v-if="showImage"
            :src="url ?? undefined"
            :alt="alt"
            :loading="eager ? 'eager' : 'lazy'"
            decoding="async"
            referrerpolicy="no-referrer"
            draggable="false"
            class="absolute inset-0 size-full object-cover"
            @error="failed = true"
        />

        <div
            v-else-if="compact"
            role="img"
            :aria-label="placeholder.title"
            :title="placeholder.title"
            class="absolute inset-0 flex items-center justify-center bg-linear-to-br from-muted via-muted/70 to-background text-muted-foreground"
        >
            <component
                :is="placeholder.icon"
                class="size-[38%] max-h-6 min-h-4 max-w-6 min-w-4"
                aria-hidden="true"
            />
        </div>

        <div
            v-else
            role="img"
            :aria-label="placeholder.title"
            class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-linear-to-br from-muted via-muted/70 to-background p-4 text-center"
        >
            <div
                aria-hidden="true"
                class="pointer-events-none absolute -top-10 -right-10 size-40 rounded-full bg-foreground/5 blur-2xl"
            />
            <div
                aria-hidden="true"
                class="pointer-events-none absolute -bottom-12 -left-8 size-44 rounded-full bg-foreground/5 blur-2xl"
            />
            <UserRound
                aria-hidden="true"
                class="pointer-events-none absolute bottom-0 left-1/2 size-[70%] -translate-x-1/2 translate-y-[18%] text-foreground/5"
                :stroke-width="1"
            />

            <span
                class="relative flex size-11 items-center justify-center rounded-full border bg-background/80 text-muted-foreground shadow-xs backdrop-blur"
            >
                <component
                    :is="placeholder.icon"
                    class="size-5"
                    aria-hidden="true"
                />
            </span>
            <span class="relative space-y-0.5">
                <span class="block text-sm font-medium text-foreground">
                    {{ placeholder.title }}
                </span>
                <span class="block text-xs text-muted-foreground">
                    {{ placeholder.hint }}
                </span>
            </span>
        </div>
    </div>
</template>
