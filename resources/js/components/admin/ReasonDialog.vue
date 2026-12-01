<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, useId, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';

/**
 * Confirmation for an administrative action that must be justified: posts a
 * required `reason` to the given URL.
 */
type Props = {
    title: string;
    description?: string;
    /** Where the reason is posted. */
    url: string;
    confirmLabel?: string;
    reasonLabel?: string;
    placeholder?: string;
    minLength?: number;
    maxLength?: number;
    destructive?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    description: undefined,
    confirmLabel: 'Confirm',
    reasonLabel: 'Reason',
    placeholder: '',
    minLength: 3,
    maxLength: 500,
    destructive: false,
});

const open = defineModel<boolean>('open', { default: false });

const reasonId = useId();

const form = useForm({ reason: '' });

const trimmedLength = computed(() => form.reason.trim().length);

watch(open, (isOpen) => {
    if (!isOpen) {
        form.reset();
        form.clearErrors();
    }
});

function submit(): void {
    if (trimmedLength.value < props.minLength) {
        form.setError(
            'reason',
            `Please give a reason of at least ${props.minLength} characters.`,
        );

        return;
    }

    form.transform((data) => ({ reason: data.reason.trim() })).post(props.url, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            open.value = false;
        },
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <form class="space-y-5" novalidate @submit.prevent="submit">
                <DialogHeader class="space-y-2">
                    <DialogTitle>{{ title }}</DialogTitle>
                    <DialogDescription v-if="description || $slots.default">
                        <slot>{{ description }}</slot>
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <div class="flex items-center justify-between gap-2">
                        <Label :for="reasonId">{{ reasonLabel }}</Label>
                        <span
                            class="text-xs text-muted-foreground tabular-nums"
                            aria-hidden="true"
                        >
                            {{ form.reason.length }}/{{ maxLength }}
                        </span>
                    </div>
                    <Textarea
                        :id="reasonId"
                        v-model="form.reason"
                        rows="3"
                        required
                        :maxlength="maxLength"
                        :placeholder="placeholder"
                        class="max-h-48 min-h-20"
                        :aria-invalid="form.errors.reason ? true : undefined"
                        @input="form.clearErrors('reason')"
                    />
                    <p class="text-xs text-muted-foreground">
                        Recorded in the audit log.
                    </p>
                    <InputError :message="form.errors.reason" />
                </div>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="open = false"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        :variant="destructive ? 'destructive' : 'default'"
                        :disabled="form.processing"
                    >
                        <Spinner v-if="form.processing" />
                        {{ confirmLabel }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
