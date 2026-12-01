<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    Camera,
    EyeOff,
    Hourglass,
    ScanFace,
    SearchX,
    ShieldCheck,
    Users,
} from '@lucide/vue';
import { useIntersectionObserver } from '@vueuse/core';
import { computed, ref, useTemplateRef, watch } from 'vue';
import MatchCard from '@/components/discovery/MatchCard.vue';
import MatchCardSkeleton from '@/components/discovery/MatchCardSkeleton.vue';
import MatchFilterBar from '@/components/discovery/MatchFilterBar.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { show as showConsent } from '@/routes/consent';
import { index as matchesIndex } from '@/routes/matches';
import { index as photosIndex } from '@/routes/photos';
import { edit as editPrivacy } from '@/routes/privacy';
import type {
    MatchCard as MatchCardData,
    MatchFilters,
    MatchState,
    MatchSummary,
} from '@/types/discovery';

type Props = {
    /** An Inertia merge prop: partial reloads append to it unless reset. */
    matches: MatchCardData[];
    next_cursor: string | null;
    filters: MatchFilters;
    summary: MatchSummary;
    unlock_price: string;
    state: MatchState;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Matches',
                href: matchesIndex(),
            },
        ],
    },
});

const page = usePage();

type Onboarding = 'consent' | 'photo' | 'paused' | 'processing';

/** What, if anything, stops this member from being matched right now. */
const onboarding = computed<Onboarding | null>(() => {
    if (!props.state.has_consent) {
        return 'consent';
    }

    if (!props.state.has_photos) {
        return 'photo';
    }

    if (!props.state.is_discoverable) {
        return 'paused';
    }

    if (!props.state.is_searchable) {
        return 'processing';
    }

    return null;
});

const hasFilters = computed(
    () =>
        props.filters.country !== null ||
        props.filters.min_age !== null ||
        props.filters.max_age !== null ||
        props.filters.hide_viewed,
);

const showFilterBar = computed(
    () =>
        props.summary.count > 0 || props.matches.length > 0 || hasFilters.value,
);

const filterErrors = computed(() => {
    const errors = page.props.errors as Record<string, string | undefined>;

    return {
        country: errors.country,
        min_age: errors.min_age,
        max_age: errors.max_age,
        sort: errors.sort,
    };
});

// --- Filtering -------------------------------------------------------------

const filtering = ref(false);

let cancelLoadMore: VoidFunction | null = null;

function filterQuery(filters: MatchFilters): Record<string, string | number> {
    const query: Record<string, string | number> = {
        sort: filters.sort,
        // Always explicit, otherwise the server falls back to the saved preference.
        hide_viewed: filters.hide_viewed ? 1 : 0,
    };

    if (filters.country !== null) {
        query.country = filters.country;
    }

    if (filters.min_age !== null) {
        query.min_age = filters.min_age;
    }

    if (filters.max_age !== null) {
        query.max_age = filters.max_age;
    }

    return query;
}

function applyFilters(filters: MatchFilters): void {
    // A page of the old result set must not land in the new one.
    cancelLoadMore?.();

    router.get(matchesIndex.url(), filterQuery(filters), {
        only: ['matches', 'next_cursor', 'filters', 'summary'],
        // New criteria start a new list instead of appending to the merged one.
        reset: ['matches'],
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            filtering.value = true;
        },
        onFinish: () => {
            filtering.value = false;
        },
    });
}

function clearFilters(): void {
    applyFilters({
        sort: 'similarity',
        country: null,
        min_age: null,
        max_age: null,
        hide_viewed: false,
    });
}

// --- Loading more ----------------------------------------------------------

const loadingMore = ref(false);
const loadMoreFailed = ref(false);

function loadMore(): void {
    if (props.next_cursor === null || loadingMore.value || filtering.value) {
        return;
    }

    let succeeded = false;

    // Reloads the current URL (which carries the filters) with the cursor
    // added. Only the merge prop and the next cursor come back, so the new
    // cards are appended; the address bar keeps pointing at the first page.
    router.reload({
        data: { cursor: props.next_cursor },
        only: ['matches', 'next_cursor'],
        preserveUrl: true,
        onCancelToken: (token) => {
            cancelLoadMore = token.cancel;
        },
        onStart: () => {
            loadingMore.value = true;
            loadMoreFailed.value = false;
        },
        onSuccess: () => {
            succeeded = true;
        },
        onCancel: () => {
            // Superseded by a filter change, not a failure.
            succeeded = true;
        },
        // Fail quietly (for example when rate limited) and offer a retry
        // instead of interrupting with an error overlay.
        onHttpException: () => false,
        onNetworkError: () => false,
        onFinish: () => {
            loadingMore.value = false;
            cancelLoadMore = null;
            loadMoreFailed.value = !succeeded;
        },
    });
}

function retryLoadMore(): void {
    loadMoreFailed.value = false;
    loadMore();
}

const sentinel = useTemplateRef<HTMLElement>('sentinel');
const sentinelVisible = ref(false);

useIntersectionObserver(
    sentinel,
    ([entry]) => {
        sentinelVisible.value = entry?.isIntersecting ?? false;
    },
    { rootMargin: '0px 0px 600px 0px' },
);

// The sentinel only exists while there is a next page.
watch(sentinel, (element) => {
    if (!element) {
        sentinelVisible.value = false;
    }
});

// Load the next page automatically as the end of the grid approaches. After
// a failure the member decides when to retry, so a broken request can never
// turn into a loop.
watch(
    [sentinelVisible, () => props.next_cursor, loadingMore, filtering],
    ([visible, cursor, loading, busy]) => {
        if (
            visible &&
            cursor !== null &&
            !loading &&
            !busy &&
            !loadMoreFailed.value
        ) {
            loadMore();
        }
    },
);

const SKELETON_COUNT = 4;
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <Head title="Matches" />

        <PageHeader
            title="Your matches"
            description="Members who opted in to face matching and look similar to you. Similarity is an estimate of visual resemblance, nothing more."
        >
            <template v-if="summary.count > 0" #actions>
                <p
                    class="inline-flex items-center gap-2 rounded-full border bg-card px-3 py-1.5 text-sm text-muted-foreground"
                >
                    <Users class="size-4" aria-hidden="true" />
                    <span>
                        <span class="font-medium text-foreground tabular-nums">
                            {{ summary.count }}
                        </span>
                        {{ summary.count === 1 ? 'match' : 'matches' }}
                    </span>
                </p>
            </template>
        </PageHeader>

        <!-- Something stops matching, but earlier results are still listed. -->
        <div
            v-if="onboarding !== null && matches.length > 0"
            class="flex flex-col gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 sm:flex-row sm:items-center sm:justify-between dark:border-amber-400/30 dark:bg-amber-500/10 dark:text-amber-100"
            role="status"
        >
            <p v-if="onboarding === 'paused'">
                Matching is paused, so you won't get new matches and other
                members can't find you.
            </p>
            <p v-else-if="onboarding === 'processing'">
                Your photo is still being processed. New matches appear once it
                is ready.
            </p>
            <p v-else-if="onboarding === 'photo'">
                Upload a photo of yourself to keep getting new matches.
            </p>
            <p v-else>
                Face matching is turned off for your account, so you won't get
                new matches.
            </p>

            <Button as-child variant="outline" size="sm" class="shrink-0">
                <Link v-if="onboarding === 'paused'" :href="editPrivacy()">
                    Privacy settings
                </Link>
                <Link
                    v-else-if="onboarding === 'consent'"
                    :href="showConsent()"
                >
                    Review consent
                </Link>
                <Link v-else :href="photosIndex()">My photos</Link>
            </Button>
        </div>

        <MatchFilterBar
            v-if="showFilterBar"
            :filters="filters"
            :countries="summary.countries"
            :errors="filterErrors"
            :busy="filtering"
            @change="applyFilters"
        />

        <section
            v-if="matches.length > 0"
            aria-label="Matches"
            :aria-busy="filtering || loadingMore"
            class="flex flex-col gap-6"
        >
            <ul
                class="grid grid-cols-1 gap-4 transition-opacity duration-200 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4"
                :class="{ 'pointer-events-none opacity-50': filtering }"
            >
                <li v-for="match in matches" :key="match.user_id">
                    <MatchCard :match="match" :unlock-price="unlock_price" />
                </li>
                <template v-if="loadingMore">
                    <li
                        v-for="index in SKELETON_COUNT"
                        :key="`skeleton-${index}`"
                    >
                        <MatchCardSkeleton />
                    </li>
                </template>
            </ul>

            <div
                v-if="next_cursor !== null"
                class="flex flex-col items-center gap-2"
            >
                <p
                    v-if="loadMoreFailed"
                    class="text-sm text-muted-foreground"
                    role="alert"
                >
                    We couldn't load more matches. Please try again in a moment.
                </p>
                <Button
                    variant="outline"
                    :disabled="loadingMore || filtering"
                    @click="retryLoadMore"
                >
                    <Spinner v-if="loadingMore" />
                    {{
                        loadingMore
                            ? 'Loading more matches…'
                            : loadMoreFailed
                              ? 'Try again'
                              : 'Load more'
                    }}
                </Button>
                <div ref="sentinel" class="h-px w-full" aria-hidden="true" />
            </div>
            <p v-else class="text-center text-sm text-muted-foreground">
                You've seen all your matches for now.
            </p>

            <p class="sr-only" aria-live="polite">
                {{ loadingMore ? 'Loading more matches' : '' }}
            </p>
        </section>

        <!-- Nothing matches the chosen filters. -->
        <EmptyState
            v-else-if="hasFilters"
            title="No matches for these filters"
            description="Try widening the age range, choosing another country or showing profiles you've already viewed."
            class="flex-1"
        >
            <template #icon><SearchX /></template>
            <template #action>
                <Button
                    variant="outline"
                    :disabled="filtering"
                    @click="clearFilters"
                >
                    <Spinner v-if="filtering" />
                    Clear filters
                </Button>
            </template>
        </EmptyState>

        <!-- Onboarding: explain exactly what is missing. -->
        <EmptyState
            v-else-if="onboarding === 'consent'"
            title="Turn on face matching to see matches"
            description="FaceMatch only compares your face with other members after you explicitly agree. You can withdraw your consent at any time."
            class="flex-1"
        >
            <template #icon><ShieldCheck /></template>
            <template #action>
                <Button as-child>
                    <Link :href="showConsent()">Review and give consent</Link>
                </Button>
            </template>
        </EmptyState>

        <EmptyState
            v-else-if="onboarding === 'photo'"
            title="Upload a photo to find your matches"
            description="Add a clear photo of your own face. It is used to find members who look similar to you and is only shown to others if you allow it."
            class="flex-1"
        >
            <template #icon><Camera /></template>
            <template #action>
                <Button as-child>
                    <Link :href="photosIndex()">Upload a photo</Link>
                </Button>
            </template>
        </EmptyState>

        <EmptyState
            v-else-if="onboarding === 'paused'"
            title="Matching is paused"
            description="You turned off discovery, so you are hidden from other members and won't receive matches. Turn it back on whenever you like."
            class="flex-1"
        >
            <template #icon><EyeOff /></template>
            <template #action>
                <Button as-child>
                    <Link :href="editPrivacy()">Open privacy settings</Link>
                </Button>
            </template>
        </EmptyState>

        <EmptyState
            v-else-if="onboarding === 'processing'"
            title="Your photo is still being processed"
            description="Matching starts once your main photo has been processed. Check its status on the photos page — if processing didn't succeed, you can retry or upload another photo there."
            class="flex-1"
        >
            <template #icon><Hourglass /></template>
            <template #action>
                <Button as-child variant="outline">
                    <Link :href="photosIndex()">Check photo status</Link>
                </Button>
            </template>
        </EmptyState>

        <EmptyState
            v-else
            title="No matches yet"
            description="We'll keep looking as new members join. There's nothing more you need to do — check back later."
            class="flex-1"
        >
            <template #icon><ScanFace /></template>
            <template #action>
                <Button as-child variant="outline">
                    <Link :href="photosIndex()">Manage my photos</Link>
                </Button>
            </template>
        </EmptyState>
    </div>
</template>
