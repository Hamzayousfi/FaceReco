<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useNow } from '@vueuse/core';
import { formatRelativeTime } from '@/components/discovery/format';
import MemberAvatar from '@/components/discovery/MemberAvatar.vue';
import { show as showConversation } from '@/routes/messages';
import type { ConversationSummary } from '@/types/discovery';

type Props = {
    conversations: ConversationSummary[];
    activeId?: string | null;
};

withDefaults(defineProps<Props>(), {
    activeId: null,
});

// Keeps "5 min. ago" honest between polls.
const now = useNow({ interval: 30_000 });

function unreadLabel(count: number): string {
    return count === 1 ? '1 unread message' : `${count} unread messages`;
}
</script>

<template>
    <ul class="flex flex-col gap-0.5 p-2">
        <li v-for="conversation in conversations" :key="conversation.id">
            <Link
                :href="showConversation(conversation.id)"
                :aria-current="
                    conversation.id === activeId ? 'page' : undefined
                "
                class="flex items-center gap-3 rounded-xl px-3 py-2.5 outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-[current=page]:bg-accent"
            >
                <MemberAvatar :label="conversation.other.label" />

                <span class="grid min-w-0 flex-1 gap-0.5">
                    <span class="flex items-baseline justify-between gap-2">
                        <span
                            class="truncate text-sm"
                            :class="
                                conversation.unread_count > 0
                                    ? 'font-semibold'
                                    : 'font-medium'
                            "
                        >
                            {{ conversation.other.label }}
                        </span>
                        <time
                            v-if="conversation.last_message"
                            :datetime="conversation.last_message.sent_at"
                            class="shrink-0 text-xs text-muted-foreground"
                        >
                            {{
                                formatRelativeTime(
                                    conversation.last_message.sent_at,
                                    now.getTime(),
                                )
                            }}
                        </time>
                    </span>

                    <span class="flex items-center justify-between gap-2">
                        <span
                            class="truncate text-sm"
                            :class="
                                conversation.unread_count > 0
                                    ? 'text-foreground'
                                    : 'text-muted-foreground'
                            "
                        >
                            <template v-if="conversation.last_message">
                                <span v-if="conversation.last_message.is_mine">
                                    You:
                                </span>
                                {{ conversation.last_message.preview }}
                            </template>
                            <template v-else>No messages yet</template>
                        </span>
                        <span
                            v-if="conversation.unread_count > 0"
                            class="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-primary px-1.5 text-xs font-semibold text-primary-foreground tabular-nums"
                        >
                            <span aria-hidden="true">
                                {{
                                    conversation.unread_count > 99
                                        ? '99+'
                                        : conversation.unread_count
                                }}
                            </span>
                            <span class="sr-only">
                                {{ unreadLabel(conversation.unread_count) }}
                            </span>
                        </span>
                    </span>
                </span>
            </Link>
        </li>
    </ul>
</template>
