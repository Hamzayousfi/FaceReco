<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowDown, ArrowLeft, CheckCheck, Flag } from '@lucide/vue';
import { usePreferredReducedMotion } from '@vueuse/core';
import { computed, nextTick, onMounted, ref, useTemplateRef, watch } from 'vue';
import {
    formatDateTime,
    formatDayLabel,
    formatTime,
    isPlaceholderLabel,
    parseServerDate,
} from '@/components/discovery/format';
import MemberActionsMenu from '@/components/discovery/MemberActionsMenu.vue';
import MemberAvatar from '@/components/discovery/MemberAvatar.vue';
import MessageComposer from '@/components/discovery/MessageComposer.vue';
import ReportUserDialog from '@/components/discovery/ReportUserDialog.vue';
import { Button } from '@/components/ui/button';
import { index as messagesIndex } from '@/routes/messages';
import type { ActiveConversation, ChatMessage } from '@/types/discovery';

type Props = {
    conversation: ActiveConversation;
};

const props = defineProps<Props>();

const emit = defineEmits<{
    sending: [];
    settled: [];
}>();

/** The server sends at most this many of the most recent messages. */
const HISTORY_LIMIT = 200;

type DayGroup = {
    key: string;
    label: string;
    messages: ChatMessage[];
};

const groups = computed<DayGroup[]>(() => {
    const result: DayGroup[] = [];

    for (const message of props.conversation.messages) {
        const date = parseServerDate(message.sent_at);
        const key = date
            ? `${date.getFullYear()}-${date.getMonth()}-${date.getDate()}`
            : 'unknown';
        const current = result[result.length - 1];

        if (current && current.key === key) {
            current.messages.push(message);
        } else {
            result.push({
                key,
                label: formatDayLabel(message.sent_at),
                messages: [message],
            });
        }
    }

    return result;
});

const lastMessage = computed<ChatMessage | undefined>(
    () => props.conversation.messages[props.conversation.messages.length - 1],
);

/** My most recent message, when the other person has read up to it. */
const seenMessageId = computed<string | null>(() => {
    const readAt = parseServerDate(props.conversation.other_last_read_at);

    if (!readAt) {
        return null;
    }

    for (
        let index = props.conversation.messages.length - 1;
        index >= 0;
        index--
    ) {
        const message = props.conversation.messages[index];

        if (message.is_mine) {
            const sentAt = parseServerDate(message.sent_at);

            return sentAt && readAt.getTime() >= sentAt.getTime()
                ? message.id
                : null;
        }
    }

    return null;
});

// --- Scrolling ---------------------------------------------------------------

const scroller = useTemplateRef<HTMLElement>('scroller');
const reducedMotion = usePreferredReducedMotion();
const hasNewBelow = ref(false);

let pinnedToBottom = true;

function scrollToBottom(smooth = false): void {
    const element = scroller.value;

    if (!element) {
        return;
    }

    element.scrollTo({
        top: element.scrollHeight,
        behavior:
            smooth && reducedMotion.value !== 'reduce' ? 'smooth' : 'auto',
    });
    hasNewBelow.value = false;
}

function onScroll(): void {
    const element = scroller.value;

    if (!element) {
        return;
    }

    pinnedToBottom =
        element.scrollHeight - element.scrollTop - element.clientHeight < 96;

    if (pinnedToBottom) {
        hasNewBelow.value = false;
    }
}

onMounted(() => scrollToBottom());

// Follow new messages while reading the end of the thread; otherwise leave
// the reader where they are and offer a way down.
watch(
    () => lastMessage.value?.id,
    (id, previous) => {
        if (id === undefined || id === previous) {
            return;
        }

        if (pinnedToBottom || lastMessage.value?.is_mine) {
            void nextTick(() => scrollToBottom(true));
        } else {
            hasNewBelow.value = true;
        }
    },
    { flush: 'post' },
);

// --- Reporting a single message ---------------------------------------------

const reportOpen = ref(false);
const reportedMessageId = ref<string | null>(null);

function reportMessage(message: ChatMessage): void {
    reportedMessageId.value = message.id;
    reportOpen.value = true;
}
</script>

<template>
    <section
        class="flex min-h-0 min-w-0 flex-1 flex-col"
        :aria-label="`Conversation with ${conversation.other.label}`"
    >
        <header class="flex items-center gap-3 border-b px-3 py-2.5 sm:px-4">
            <Button
                as-child
                variant="ghost"
                size="icon-sm"
                class="-ml-1 md:hidden"
            >
                <Link
                    :href="messagesIndex()"
                    aria-label="Back to conversations"
                >
                    <ArrowLeft aria-hidden="true" />
                </Link>
            </Button>

            <MemberAvatar :label="conversation.other.label" class="size-9" />

            <div class="min-w-0 flex-1">
                <h2 class="truncate text-sm font-semibold">
                    {{ conversation.other.label }}
                </h2>
                <p
                    v-if="conversation.other.user_id === null"
                    class="truncate text-xs text-muted-foreground"
                >
                    This account no longer exists
                </p>
            </div>

            <MemberActionsMenu
                v-if="conversation.other.user_id !== null"
                :user-id="conversation.other.user_id"
                :label="conversation.other.label"
                show-profile-link
            />
        </header>

        <div class="relative min-h-0 flex-1">
            <div
                ref="scroller"
                class="absolute inset-0 overflow-y-auto overscroll-contain px-3 py-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset sm:px-4"
                role="log"
                aria-live="polite"
                aria-label="Messages"
                tabindex="0"
                @scroll.passive="onScroll"
            >
                <p
                    v-if="conversation.messages.length === 0"
                    class="flex h-full items-center justify-center px-6 text-center text-sm text-muted-foreground"
                >
                    No messages yet. Say hello to start the conversation.
                </p>

                <template v-else>
                    <p
                        v-if="conversation.messages.length >= HISTORY_LIMIT"
                        class="mb-4 text-center text-xs text-muted-foreground"
                    >
                        Showing the most recent {{ HISTORY_LIMIT }} messages.
                    </p>

                    <div
                        v-for="group in groups"
                        :key="group.key"
                        class="space-y-1.5"
                    >
                        <p class="sticky top-0 z-10 my-3 flex justify-center">
                            <span
                                class="rounded-full border bg-background/90 px-3 py-1 text-xs text-muted-foreground backdrop-blur"
                            >
                                {{ group.label }}
                            </span>
                        </p>

                        <div
                            v-for="message in group.messages"
                            :key="message.id"
                            class="group/message flex flex-col"
                            :class="
                                message.is_mine ? 'items-end' : 'items-start'
                            "
                        >
                            <div
                                class="flex max-w-[85%] items-end gap-1 sm:max-w-[70%]"
                            >
                                <p
                                    class="min-w-0 rounded-2xl px-3.5 py-2 text-sm leading-relaxed break-words whitespace-pre-wrap"
                                    :class="
                                        message.is_mine
                                            ? 'rounded-br-md bg-primary text-primary-foreground'
                                            : 'rounded-bl-md bg-muted text-foreground'
                                    "
                                >
                                    <span class="sr-only">
                                        {{
                                            message.is_mine
                                                ? 'You:'
                                                : `${conversation.other.label}:`
                                        }}
                                    </span>
                                    {{ message.body }}
                                </p>

                                <Button
                                    v-if="
                                        !message.is_mine &&
                                        conversation.other.user_id !== null
                                    "
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                    class="size-7 shrink-0 text-muted-foreground opacity-0 group-focus-within/message:opacity-100 group-hover/message:opacity-100 focus-visible:opacity-100 [@media(hover:none)]:opacity-70"
                                    aria-label="Report this message"
                                    @click="reportMessage(message)"
                                >
                                    <Flag class="size-3.5" aria-hidden="true" />
                                </Button>
                            </div>

                            <p
                                class="mt-0.5 flex items-center gap-1.5 px-1 text-[0.6875rem] text-muted-foreground"
                            >
                                <time
                                    :datetime="message.sent_at"
                                    :title="formatDateTime(message.sent_at)"
                                >
                                    {{ formatTime(message.sent_at) }}
                                </time>
                                <span
                                    v-if="message.id === seenMessageId"
                                    class="inline-flex items-center gap-0.5 font-medium"
                                >
                                    <CheckCheck
                                        class="size-3"
                                        aria-hidden="true"
                                    />
                                    Seen
                                </span>
                            </p>
                        </div>
                    </div>
                </template>
            </div>

            <Button
                v-if="hasNewBelow"
                type="button"
                size="sm"
                class="absolute bottom-3 left-1/2 -translate-x-1/2 rounded-full shadow-md"
                @click="scrollToBottom(true)"
            >
                <ArrowDown aria-hidden="true" />
                New messages
            </Button>
        </div>

        <MessageComposer
            :conversation-id="conversation.id"
            :can-send="conversation.can_send"
            :recipient="
                isPlaceholderLabel(conversation.other.label)
                    ? ''
                    : conversation.other.label
            "
            @sending="emit('sending')"
            @settled="emit('settled')"
        />

        <ReportUserDialog
            v-if="conversation.other.user_id !== null"
            v-model:open="reportOpen"
            :user-id="conversation.other.user_id"
            :label="conversation.other.label"
            :message-id="reportedMessageId"
        />
    </section>
</template>
