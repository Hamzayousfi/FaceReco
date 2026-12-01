<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { LockOpen, MapPin, MessageCircle } from '@lucide/vue';
import { countryName, formatDate } from '@/components/discovery/format';
import MatchPhoto from '@/components/discovery/MatchPhoto.vue';
import PaginationLinks from '@/components/discovery/PaginationLinks.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { store as storeConversation } from '@/routes/conversations';
import { index as matchesIndex, show as showMatch } from '@/routes/matches';
import { index as unlocksIndex } from '@/routes/unlocks';
import type {
    Paginated,
    ProfileDetails,
    UnlockedProfile,
} from '@/types/discovery';

type Props = {
    unlocks: Paginated<UnlockedProfile>;
};

defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Unlocked profiles',
                href: unlocksIndex(),
            },
        ],
    },
});

function locationOf(profile: ProfileDetails): string {
    return [profile.fields.city, countryName(profile.fields.country)]
        .filter((part): part is string => Boolean(part))
        .join(', ');
}
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <Head title="Unlocked profiles" />

        <PageHeader
            title="Unlocked profiles"
            description="Profiles you've unlocked. What you see always follows each person's current privacy settings."
        />

        <template v-if="unlocks.data.length > 0">
            <ul
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4"
            >
                <li
                    v-for="unlock in unlocks.data"
                    :key="unlock.profile.user_id"
                >
                    <article
                        class="group relative flex h-full flex-col overflow-hidden rounded-2xl border bg-card text-card-foreground shadow-xs transition-[box-shadow,translate] duration-200 hover:-translate-y-0.5 hover:shadow-lg motion-reduce:transition-none motion-reduce:hover:translate-y-0"
                    >
                        <MatchPhoto
                            :url="unlock.profile.photo_url"
                            unlocked
                            class="aspect-[4/5] w-full"
                        />

                        <div class="flex flex-1 flex-col gap-4 p-4">
                            <div class="min-w-0 space-y-1">
                                <h2
                                    class="truncate text-base leading-tight font-semibold"
                                >
                                    <Link
                                        :href="
                                            showMatch(unlock.profile.user_id)
                                        "
                                        class="outline-none after:absolute after:inset-0 after:rounded-2xl focus-visible:after:ring-2 focus-visible:after:ring-ring focus-visible:after:ring-inset"
                                    >
                                        {{ unlock.profile.label }}
                                    </Link>
                                </h2>

                                <p
                                    class="flex min-h-5 flex-wrap items-center gap-x-2 gap-y-0.5 text-sm text-muted-foreground"
                                >
                                    <span
                                        v-if="
                                            unlock.profile.fields.age !==
                                            undefined
                                        "
                                    >
                                        Age {{ unlock.profile.fields.age }}
                                    </span>
                                    <span
                                        v-if="locationOf(unlock.profile)"
                                        class="inline-flex min-w-0 items-center gap-1"
                                    >
                                        <MapPin
                                            class="size-3.5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span class="truncate">
                                            {{ locationOf(unlock.profile) }}
                                        </span>
                                    </span>
                                </p>
                            </div>

                            <p
                                v-if="unlock.profile.fields.bio"
                                class="line-clamp-2 text-sm break-words text-muted-foreground"
                            >
                                {{ unlock.profile.fields.bio }}
                            </p>

                            <div class="mt-auto space-y-3">
                                <p
                                    class="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-700 dark:text-emerald-300"
                                >
                                    <LockOpen
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                    <template v-if="unlock.unlocked_at">
                                        Unlocked
                                        <time :datetime="unlock.unlocked_at">
                                            {{ formatDate(unlock.unlocked_at) }}
                                        </time>
                                    </template>
                                    <template v-else>Unlocked</template>
                                </p>

                                <div class="relative z-10 flex gap-2">
                                    <Button
                                        as-child
                                        variant="secondary"
                                        class="flex-1"
                                    >
                                        <Link
                                            :href="
                                                showMatch(
                                                    unlock.profile.user_id,
                                                )
                                            "
                                        >
                                            View profile
                                        </Link>
                                    </Button>

                                    <Form
                                        v-if="unlock.profile.accepts_messages"
                                        :action="
                                            storeConversation(
                                                unlock.profile.user_id,
                                            )
                                        "
                                        class="flex-1"
                                        v-slot="{ processing }"
                                    >
                                        <Button
                                            type="submit"
                                            class="w-full"
                                            :disabled="processing"
                                        >
                                            <Spinner v-if="processing" />
                                            <MessageCircle
                                                v-else
                                                aria-hidden="true"
                                            />
                                            Message
                                        </Button>
                                    </Form>
                                </div>
                            </div>
                        </div>
                    </article>
                </li>
            </ul>

            <PaginationLinks :paginator="unlocks" noun="profiles" />
        </template>

        <EmptyState
            v-else
            title="You haven't unlocked any profiles yet"
            description="When you unlock a match, their profile is saved here so you can come back to it or send a message."
            class="flex-1"
        >
            <template #icon><LockOpen /></template>
            <template #action>
                <Button as-child>
                    <Link :href="matchesIndex()">Browse your matches</Link>
                </Button>
            </template>
        </EmptyState>
    </div>
</template>
