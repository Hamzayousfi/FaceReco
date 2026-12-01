<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Lock,
    LockOpen,
    MapPin,
    MessageCircle,
    MessageCircleOff,
} from '@lucide/vue';
import { computed } from 'vue';
import {
    contactMethodLabel,
    countryName,
    personReference,
} from '@/components/discovery/format';
import MatchPhoto from '@/components/discovery/MatchPhoto.vue';
import MemberActionsMenu from '@/components/discovery/MemberActionsMenu.vue';
import ProfileCompletion from '@/components/discovery/ProfileCompletion.vue';
import SimilarityBadge from '@/components/discovery/SimilarityBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { store as storeConversation } from '@/routes/conversations';
import { index as matchesIndex } from '@/routes/matches';
import { create as createUnlock } from '@/routes/unlocks';
import type { ProfileDetails } from '@/types/discovery';

type Props = {
    profile: ProfileDetails;
    unlock_price: string;
    can_unlock: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Matches',
                href: matchesIndex(),
            },
            {
                title: 'Profile',
                href: '#',
            },
        ],
    },
});

const fields = computed(() => props.profile.fields);

const location = computed(() =>
    [fields.value.city, countryName(fields.value.country)]
        .filter((part): part is string => Boolean(part))
        .join(', '),
);

const interests = computed(() => fields.value.interests ?? []);
const languages = computed(() => fields.value.languages ?? []);

const contactHref = computed(() => {
    const contact = fields.value.contact;

    if (!contact) {
        return null;
    }

    if (contact.method === 'email') {
        return `mailto:${contact.value}`;
    }

    if (contact.method === 'phone') {
        return `tel:${contact.value.replace(/[^\d+]/g, '')}`;
    }

    return null;
});

const hasDetails = computed(
    () =>
        fields.value.age !== undefined ||
        Boolean(fields.value.gender) ||
        Boolean(location.value) ||
        Boolean(fields.value.bio) ||
        interests.value.length > 0 ||
        languages.value.length > 0 ||
        fields.value.contact !== undefined,
);
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <Head :title="profile.label" />

        <div>
            <Button as-child variant="ghost" size="sm" class="-ml-2">
                <Link :href="matchesIndex()">
                    <ArrowLeft aria-hidden="true" />
                    Back to matches
                </Link>
            </Button>
        </div>

        <div
            class="mx-auto grid w-full max-w-5xl gap-6 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)] lg:gap-10"
        >
            <div class="lg:sticky lg:top-6 lg:self-start">
                <MatchPhoto
                    :url="profile.photo_url"
                    :unlocked="profile.is_unlocked"
                    eager
                    class="mx-auto aspect-[4/5] w-full max-w-sm rounded-2xl border shadow-sm lg:max-w-none"
                />
            </div>

            <div class="flex min-w-0 flex-col gap-6">
                <header class="space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <h1
                            class="min-w-0 text-2xl font-semibold tracking-tight text-balance break-words sm:text-3xl"
                        >
                            {{ profile.label }}
                        </h1>
                        <MemberActionsMenu
                            :user-id="profile.user_id"
                            :label="profile.label"
                            variant="outline"
                        />
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <SimilarityBadge
                            v-if="profile.similarity"
                            :similarity="profile.similarity"
                        />
                        <span
                            v-if="profile.is_unlocked"
                            class="inline-flex items-center gap-1.5 rounded-full border border-emerald-300 bg-emerald-50 px-2.5 py-1 text-xs leading-none font-medium text-emerald-900 dark:border-emerald-700 dark:bg-emerald-950 dark:text-emerald-100"
                        >
                            <LockOpen class="size-3" aria-hidden="true" />
                            Unlocked
                        </span>
                    </div>

                    <p
                        v-if="
                            fields.age !== undefined ||
                            fields.gender ||
                            location
                        "
                        class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground"
                    >
                        <span v-if="fields.age !== undefined">
                            Age {{ fields.age }}
                        </span>
                        <span v-if="fields.gender">{{ fields.gender }}</span>
                        <span
                            v-if="location"
                            class="inline-flex items-center gap-1"
                        >
                            <MapPin class="size-3.5" aria-hidden="true" />
                            {{ location }}
                        </span>
                    </p>
                </header>

                <section
                    v-if="fields.bio"
                    aria-labelledby="profile-about"
                    class="space-y-2"
                >
                    <h2
                        id="profile-about"
                        class="text-sm font-medium text-muted-foreground"
                    >
                        About
                    </h2>
                    <p
                        class="text-base leading-relaxed break-words whitespace-pre-line"
                    >
                        {{ fields.bio }}
                    </p>
                </section>

                <section
                    v-if="interests.length > 0"
                    aria-labelledby="profile-interests"
                    class="space-y-2"
                >
                    <h2
                        id="profile-interests"
                        class="text-sm font-medium text-muted-foreground"
                    >
                        Interests
                    </h2>
                    <ul class="flex flex-wrap gap-2">
                        <li v-for="interest in interests" :key="interest">
                            <Badge
                                variant="secondary"
                                class="px-3 py-1 text-sm font-normal"
                            >
                                {{ interest }}
                            </Badge>
                        </li>
                    </ul>
                </section>

                <section
                    v-if="languages.length > 0"
                    aria-labelledby="profile-languages"
                    class="space-y-2"
                >
                    <h2
                        id="profile-languages"
                        class="text-sm font-medium text-muted-foreground"
                    >
                        Languages
                    </h2>
                    <ul class="flex flex-wrap gap-2">
                        <li v-for="language in languages" :key="language">
                            <Badge
                                variant="outline"
                                class="px-3 py-1 text-sm font-normal"
                            >
                                {{ language }}
                            </Badge>
                        </li>
                    </ul>
                </section>

                <section
                    v-if="fields.contact"
                    aria-labelledby="profile-contact"
                    class="space-y-2"
                >
                    <h2
                        id="profile-contact"
                        class="text-sm font-medium text-muted-foreground"
                    >
                        Contact
                    </h2>
                    <dl
                        class="flex flex-wrap items-baseline gap-x-3 gap-y-1 rounded-xl border bg-card px-4 py-3"
                    >
                        <dt class="text-sm text-muted-foreground">
                            {{ contactMethodLabel(fields.contact.method) }}
                        </dt>
                        <dd class="min-w-0 font-medium break-all">
                            <a
                                v-if="contactHref"
                                :href="contactHref"
                                class="underline decoration-neutral-300 underline-offset-4 hover:decoration-current dark:decoration-neutral-500"
                            >
                                {{ fields.contact.value }}
                            </a>
                            <template v-else>
                                {{ fields.contact.value }}
                            </template>
                        </dd>
                    </dl>
                </section>

                <p
                    v-if="!hasDetails"
                    class="rounded-xl border border-dashed px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    {{
                        profile.is_unlocked
                            ? "This person hasn't shared any further details."
                            : "This person doesn't share any details publicly."
                    }}
                </p>

                <ProfileCompletion
                    :value="profile.profile_completion"
                    class="max-w-sm"
                />

                <!-- Locked: what unlocking would add, and the way to do it. -->
                <section
                    v-if="!profile.is_unlocked"
                    aria-labelledby="profile-locked"
                    class="space-y-4 rounded-2xl border bg-muted/40 p-5"
                >
                    <div class="flex items-start gap-3">
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-full border bg-background text-muted-foreground"
                        >
                            <Lock class="size-4" aria-hidden="true" />
                        </span>
                        <div class="space-y-1">
                            <h2 id="profile-locked" class="font-medium">
                                Locked
                            </h2>
                            <p
                                v-if="profile.locked_fields.length > 0"
                                class="text-sm text-muted-foreground"
                            >
                                Unlocking this profile reveals the details
                                {{ personReference(profile.label) }} shares with
                                people who unlock them:
                            </p>
                            <p v-else class="text-sm text-muted-foreground">
                                This person doesn't currently share any extra
                                profile details after unlocking.
                            </p>
                        </div>
                    </div>

                    <ul
                        v-if="profile.locked_fields.length > 0"
                        class="flex flex-wrap gap-2"
                    >
                        <li
                            v-for="field in profile.locked_fields"
                            :key="field"
                            class="inline-flex items-center gap-1.5 rounded-full border bg-background px-3 py-1 text-sm"
                        >
                            <Lock
                                class="size-3 text-muted-foreground"
                                aria-hidden="true"
                            />
                            {{ field }}
                        </li>
                    </ul>

                    <div
                        v-if="can_unlock"
                        class="flex flex-col gap-3 border-t pt-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <p class="text-sm text-muted-foreground">
                            One-time payment. After unlocking you can also
                            message this person if they accept messages.
                        </p>
                        <Button as-child class="shrink-0">
                            <Link :href="createUnlock(profile.user_id)">
                                <LockOpen aria-hidden="true" />
                                Unlock for {{ unlock_price }}
                            </Link>
                        </Button>
                    </div>
                    <p
                        v-else
                        class="border-t pt-4 text-sm text-muted-foreground"
                    >
                        This profile can't be unlocked at the moment.
                    </p>
                </section>

                <!-- Unlocked: messaging. -->
                <section
                    v-else
                    aria-labelledby="profile-message"
                    class="rounded-2xl border bg-card p-5"
                >
                    <h2 id="profile-message" class="sr-only">Messaging</h2>

                    <Form
                        v-if="profile.accepts_messages"
                        :action="storeConversation(profile.user_id)"
                        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                        v-slot="{ processing }"
                    >
                        <p class="text-sm text-muted-foreground">
                            You've unlocked this profile. Say hello in a private
                            conversation.
                        </p>
                        <Button
                            type="submit"
                            class="shrink-0"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            <MessageCircle v-else aria-hidden="true" />
                            Send a message
                        </Button>
                    </Form>

                    <p
                        v-else
                        class="flex items-start gap-3 text-sm text-muted-foreground"
                    >
                        <MessageCircleOff
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        This person isn't accepting messages right now.
                    </p>
                </section>
            </div>
        </div>
    </div>
</template>
