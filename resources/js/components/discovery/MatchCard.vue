<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Eye, Lock, LockOpen, MapPin } from '@lucide/vue';
import { computed } from 'vue';
import { countryName } from '@/components/discovery/format';
import MatchPhoto from '@/components/discovery/MatchPhoto.vue';
import MemberActionsMenu from '@/components/discovery/MemberActionsMenu.vue';
import ProfileCompletion from '@/components/discovery/ProfileCompletion.vue';
import SimilarityBadge from '@/components/discovery/SimilarityBadge.vue';
import { Button } from '@/components/ui/button';
import { show as showMatch } from '@/routes/matches';
import { create as createUnlock } from '@/routes/unlocks';
import type { MatchCard } from '@/types/discovery';

type Props = {
    match: MatchCard;
    /** Formatted one-time price, e.g. "4.99 EUR". */
    unlockPrice: string;
};

const props = defineProps<Props>();

const location = computed(() =>
    [props.match.city, countryName(props.match.country)]
        .filter((part): part is string => Boolean(part))
        .join(', '),
);
</script>

<template>
    <article
        class="group relative flex h-full flex-col overflow-hidden rounded-2xl border bg-card text-card-foreground shadow-xs transition-[box-shadow,translate] duration-200 hover:-translate-y-0.5 hover:shadow-lg motion-reduce:transition-none motion-reduce:hover:translate-y-0"
    >
        <div class="relative">
            <MatchPhoto
                :url="match.photo_url"
                :unlocked="match.is_unlocked"
                class="aspect-[4/5] w-full"
            />

            <div
                class="absolute inset-x-3 top-3 flex items-start justify-between gap-2"
            >
                <SimilarityBadge :similarity="match.similarity" />
                <MemberActionsMenu
                    :user-id="match.user_id"
                    :label="match.label"
                    variant="overlay"
                    class="relative z-10"
                />
            </div>

            <span
                v-if="match.is_viewed"
                class="absolute bottom-3 left-3 inline-flex items-center gap-1 rounded-full border border-border/60 bg-background/85 px-2 py-1 text-xs leading-none font-medium text-foreground shadow-xs backdrop-blur"
            >
                <Eye class="size-3" aria-hidden="true" />
                Viewed
            </span>
        </div>

        <div class="flex flex-1 flex-col gap-4 p-4">
            <div class="min-w-0 space-y-1">
                <h2 class="truncate text-base leading-tight font-semibold">
                    <Link
                        :href="showMatch(match.user_id)"
                        class="outline-none after:absolute after:inset-0 after:rounded-2xl focus-visible:after:ring-2 focus-visible:after:ring-ring focus-visible:after:ring-inset"
                    >
                        {{ match.label }}
                    </Link>
                </h2>

                <p
                    class="flex min-h-5 flex-wrap items-center gap-x-2 gap-y-0.5 text-sm text-muted-foreground"
                >
                    <span v-if="match.age !== null">Age {{ match.age }}</span>
                    <span
                        v-if="match.age !== null && location"
                        aria-hidden="true"
                    >
                        ·
                    </span>
                    <span
                        v-if="location"
                        class="inline-flex min-w-0 items-center gap-1"
                    >
                        <MapPin class="size-3.5 shrink-0" aria-hidden="true" />
                        <span class="truncate">{{ location }}</span>
                    </span>
                    <span v-if="match.age === null && !location">
                        No public details
                    </span>
                </p>
            </div>

            <ProfileCompletion :value="match.profile_completion" />

            <div class="mt-auto space-y-3">
                <p
                    v-if="match.is_unlocked"
                    class="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-700 dark:text-emerald-300"
                >
                    <LockOpen class="size-3.5" aria-hidden="true" />
                    Unlocked
                </p>
                <p
                    v-else
                    class="inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
                >
                    <Lock class="size-3.5" aria-hidden="true" />
                    More details after unlocking
                </p>

                <Button
                    v-if="match.is_unlocked"
                    as-child
                    variant="secondary"
                    class="relative z-10 w-full"
                >
                    <Link :href="showMatch(match.user_id)">View profile</Link>
                </Button>
                <Button v-else as-child class="relative z-10 w-full">
                    <Link :href="createUnlock(match.user_id)">
                        <LockOpen aria-hidden="true" />
                        Unlock for {{ unlockPrice }}
                    </Link>
                </Button>
            </div>
        </div>
    </article>
</template>
