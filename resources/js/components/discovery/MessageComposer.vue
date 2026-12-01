<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { MessageCircleOff, SendHorizontal } from '@lucide/vue';
import { computed, nextTick, useId, useTemplateRef } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { send as sendMessage } from '@/routes/messages';

type Props = {
    conversationId: string;
    canSend: boolean;
    /** Name used in the placeholder, when the other person shares one. */
    recipient?: string;
};

const props = withDefaults(defineProps<Props>(), {
    recipient: '',
});

const emit = defineEmits<{
    /** A message is on its way: pause anything that could overwrite the thread. */
    sending: [];
    /** The request finished, successfully or not. */
    settled: [];
    sent: [];
}>();

const MAX_LENGTH = 2000;

const inputId = useId();
const hintId = useId();
const errorId = useId();

const field = useTemplateRef<{ $el: HTMLTextAreaElement }>('field');

const form = useForm({ body: '' });

const length = computed(() => form.body.length);
const isEmpty = computed(() => form.body.trim() === '');
const tooLong = computed(() => length.value > MAX_LENGTH);

function submit(): void {
    if (!props.canSend || form.processing || isEmpty.value || tooLong.value) {
        return;
    }

    emit('sending');

    // An in-flight poll predates this message and must not land after it.
    router.cancelAll({ async: true, sync: false, prefetch: false });

    form.transform((data) => ({ body: data.body.trim() })).post(
        sendMessage.url(props.conversationId),
        {
            preserveScroll: true,
            preserveState: true,
            only: ['conversations', 'active', 'unreadMessages'],
            onSuccess: () => {
                form.reset();
                emit('sent');
                void nextTick(() => field.value?.$el.focus());
            },
            onFinish: () => {
                emit('settled');
            },
        },
    );
}

function onKeydown(event: KeyboardEvent): void {
    // Enter sends; Shift+Enter (and Enter while composing with an IME) does not.
    if (event.key !== 'Enter' || event.shiftKey || event.isComposing) {
        return;
    }

    event.preventDefault();
    submit();
}
</script>

<template>
    <div class="border-t bg-background p-3 sm:p-4">
        <form
            v-if="canSend"
            class="space-y-2"
            novalidate
            @submit.prevent="submit"
        >
            <div class="flex items-end gap-2">
                <label :for="inputId" class="sr-only">Message</label>
                <Textarea
                    :id="inputId"
                    ref="field"
                    v-model="form.body"
                    rows="1"
                    :maxlength="MAX_LENGTH"
                    :placeholder="
                        recipient ? `Message ${recipient}` : 'Write a message'
                    "
                    autocomplete="off"
                    enterkeyhint="send"
                    class="max-h-40 min-h-10 resize-none"
                    :aria-describedby="`${hintId} ${errorId}`"
                    :aria-invalid="form.errors.body ? true : undefined"
                    @keydown="onKeydown"
                    @input="form.clearErrors('body')"
                />
                <Button
                    type="submit"
                    size="icon-lg"
                    class="shrink-0 rounded-full"
                    :disabled="form.processing || isEmpty || tooLong"
                    aria-label="Send message"
                >
                    <Spinner v-if="form.processing" />
                    <SendHorizontal v-else aria-hidden="true" />
                </Button>
            </div>

            <div class="flex items-start justify-between gap-3">
                <div :id="errorId" class="min-w-0" aria-live="polite">
                    <InputError :message="form.errors.body" />
                </div>
                <p
                    :id="hintId"
                    class="ml-auto shrink-0 text-xs text-muted-foreground"
                >
                    <span class="hidden sm:inline">
                        Enter to send · Shift + Enter for a new line ·
                    </span>
                    <span
                        class="tabular-nums"
                        :class="{
                            'font-medium text-destructive':
                                length >= MAX_LENGTH,
                        }"
                    >
                        {{ length }}/{{ MAX_LENGTH }}
                    </span>
                </p>
            </div>
        </form>

        <p
            v-else
            class="flex items-start gap-3 rounded-xl bg-muted/60 px-4 py-3 text-sm text-muted-foreground"
            role="status"
        >
            <MessageCircleOff
                class="mt-0.5 size-4 shrink-0"
                aria-hidden="true"
            />
            <span>
                You can't send messages in this conversation. This happens when
                an account is no longer available or when one of you has blocked
                the other.
            </span>
        </p>
    </div>
</template>
