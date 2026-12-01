<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { MessageCircle, MessagesSquare } from '@lucide/vue';
import { computed } from 'vue';
import ConversationList from '@/components/discovery/ConversationList.vue';
import MessageThread from '@/components/discovery/MessageThread.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { index as matchesIndex } from '@/routes/matches';
import { index as messagesIndex } from '@/routes/messages';
import { index as unlocksIndex } from '@/routes/unlocks';
import type {
    ActiveConversation,
    ConversationSummary,
} from '@/types/discovery';

type Props = {
    conversations: ConversationSummary[];
    /** The open conversation, or null on the conversation list. */
    active: ActiveConversation | null;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Messages',
                href: messagesIndex(),
            },
        ],
    },
});

const title = computed(() =>
    props.active ? `${props.active.other.label} · Messages` : 'Messages',
);

// Messaging is refreshed by polling. "rest" waits for one refresh to finish
// before scheduling the next, and failures stay silent: the next poll retries.
const { start, stop } = usePoll(
    5000,
    () => ({
        only: props.active
            ? ['conversations', 'active', 'unreadMessages']
            : ['conversations', 'unreadMessages'],
        onHttpException: () => false,
        onNetworkError: () => false,
    }),
    { mode: 'rest' },
);
</script>

<template>
    <div
        class="flex h-[calc(100svh-4rem)] min-h-96 flex-col md:h-[calc(100svh-5rem)] md:p-4"
    >
        <Head :title="title" />

        <h1 class="sr-only">Messages</h1>

        <EmptyState
            v-if="conversations.length === 0 && active === null"
            title="No conversations yet"
            description="After you unlock a profile you can message that person, as long as they accept messages. Your conversations will appear here."
            class="m-4 flex-1 md:m-0"
        >
            <template #icon><MessagesSquare /></template>
            <template #action>
                <Button as-child>
                    <Link :href="unlocksIndex()">Unlocked profiles</Link>
                </Button>
                <Button as-child variant="outline">
                    <Link :href="matchesIndex()">Browse matches</Link>
                </Button>
            </template>
        </EmptyState>

        <div
            v-else
            class="flex min-h-0 flex-1 overflow-hidden bg-background md:rounded-2xl md:border md:shadow-xs"
        >
            <!-- Conversation list: the whole screen on phones until one is opened. -->
            <aside
                class="min-h-0 w-full flex-col md:flex md:w-80 md:shrink-0 md:border-r lg:w-96"
                :class="active === null ? 'flex' : 'hidden'"
                aria-label="Conversations"
            >
                <div class="flex items-center gap-2 border-b px-4 py-3.5">
                    <MessageCircle
                        class="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <h2 class="text-sm font-semibold">Conversations</h2>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain">
                    <ConversationList
                        v-if="conversations.length > 0"
                        :conversations="conversations"
                        :active-id="active?.id ?? null"
                    />
                    <p
                        v-else
                        class="px-6 py-10 text-center text-sm text-muted-foreground"
                    >
                        No other conversations.
                    </p>
                </div>
            </aside>

            <MessageThread
                v-if="active !== null"
                :key="active.id"
                :conversation="active"
                @sending="stop"
                @settled="start"
            />

            <div
                v-else
                class="hidden min-w-0 flex-1 items-center justify-center p-6 md:flex"
            >
                <EmptyState
                    title="Select a conversation"
                    description="Choose a conversation from the list to read and reply to messages."
                    class="border-none"
                >
                    <template #icon><MessageCircle /></template>
                </EmptyState>
            </div>
        </div>
    </div>
</template>
