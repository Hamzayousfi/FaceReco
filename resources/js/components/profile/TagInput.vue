<script setup lang="ts">
import { X } from '@lucide/vue';
import { computed, ref, useTemplateRef } from 'vue';
import { cn } from '@/lib/utils';

type Props = {
    id: string;
    /** Maximum number of tags. */
    max: number;
    /** Maximum characters per tag. */
    maxLength?: number;
    placeholder?: string;
    /** Singular noun used in screen-reader text, e.g. "interest". */
    itemLabel?: string;
    invalid?: boolean;
    describedBy?: string;
};

const props = withDefaults(defineProps<Props>(), {
    maxLength: 30,
    placeholder: 'Type and press Enter',
    itemLabel: 'item',
    invalid: false,
    describedBy: undefined,
});

const tags = defineModel<string[]>({ required: true });

const draft = ref('');
const announcement = ref('');
const input = useTemplateRef<HTMLInputElement>('input');

const isFull = computed(() => tags.value.length >= props.max);

function normalise(value: string): string {
    return value.replace(/\s+/g, ' ').trim().slice(0, props.maxLength);
}

function addTags(raw: string): void {
    const candidates = raw.split(',').map(normalise).filter(Boolean);

    if (candidates.length === 0) {
        draft.value = '';

        return;
    }

    const next = [...tags.value];
    const added: string[] = [];

    for (const candidate of candidates) {
        if (next.length >= props.max) {
            break;
        }

        const exists = next.some(
            (tag) => tag.toLowerCase() === candidate.toLowerCase(),
        );

        if (!exists) {
            next.push(candidate);
            added.push(candidate);
        }
    }

    if (added.length > 0) {
        tags.value = next;
        announcement.value = `Added ${added.join(', ')}.`;
    } else if (next.length >= props.max) {
        announcement.value = `You can add up to ${props.max}.`;
    } else {
        announcement.value = `${candidates[0]} is already in the list.`;
    }

    draft.value = '';
}

function removeTag(index: number): void {
    const removed = tags.value[index];

    tags.value = tags.value.filter((_, position) => position !== index);
    announcement.value = `Removed ${removed}.`;
    input.value?.focus();
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' || event.key === ',') {
        // Never let Enter submit the surrounding form from this field.
        event.preventDefault();
        addTags(draft.value);

        return;
    }

    if (
        event.key === 'Backspace' &&
        draft.value === '' &&
        tags.value.length > 0
    ) {
        removeTag(tags.value.length - 1);
    }
}

function onPaste(event: ClipboardEvent): void {
    const text = event.clipboardData?.getData('text') ?? '';

    if (text.includes(',')) {
        event.preventDefault();
        addTags(`${draft.value}${text}`);
    }
}
</script>

<template>
    <div class="grid gap-2">
        <div
            :class="
                cn(
                    'flex min-h-9 w-full flex-wrap items-center gap-1.5 rounded-md border border-input bg-transparent px-2 py-1.5 shadow-xs transition-[color,box-shadow] dark:bg-input/30',
                    'focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50',
                    invalid &&
                        'border-destructive ring-destructive/20 dark:ring-destructive/40',
                )
            "
            @click="input?.focus()"
        >
            <ul
                v-if="tags.length > 0"
                class="contents"
                :aria-label="`Selected ${itemLabel}s`"
            >
                <li
                    v-for="(tag, index) in tags"
                    :key="tag"
                    class="inline-flex max-w-full items-center gap-1 rounded-md bg-secondary py-0.5 pr-1 pl-2 text-sm text-secondary-foreground"
                >
                    <span class="truncate">{{ tag }}</span>
                    <button
                        type="button"
                        class="inline-flex size-5 shrink-0 items-center justify-center rounded-sm text-muted-foreground outline-none hover:bg-background hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                        :aria-label="`Remove ${tag}`"
                        @click.stop="removeTag(index)"
                    >
                        <X class="size-3.5" aria-hidden="true" />
                    </button>
                </li>
            </ul>
            <input
                :id="id"
                ref="input"
                v-model="draft"
                type="text"
                class="h-6 min-w-24 flex-1 bg-transparent px-1 text-base outline-none placeholder:text-muted-foreground disabled:cursor-not-allowed md:text-sm"
                :placeholder="isFull ? 'Limit reached' : placeholder"
                :maxlength="maxLength"
                :disabled="isFull"
                :aria-invalid="invalid || undefined"
                :aria-describedby="
                    [describedBy, `${id}-count`].filter(Boolean).join(' ')
                "
                autocomplete="off"
                autocapitalize="off"
                enterkeyhint="enter"
                @keydown="onKeydown"
                @paste="onPaste"
                @blur="addTags(draft)"
            />
        </div>
        <p :id="`${id}-count`" class="text-xs text-muted-foreground">
            {{ tags.length }} of {{ max }} added. Press Enter or comma to add;
            up to {{ maxLength }} characters each.
        </p>
        <p class="sr-only" role="status" aria-live="polite">
            {{ announcement }}
        </p>
    </div>
</template>
