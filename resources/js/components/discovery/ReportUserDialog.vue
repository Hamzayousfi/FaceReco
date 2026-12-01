<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, useId, watch } from 'vue';
import { personReference, REPORT_REASONS } from '@/components/discovery/format';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { report } from '@/routes/users';
import type { ReportReason } from '@/types/discovery';

type Props = {
    userId: string;
    /** How the other person appears to the viewer (never more than they share). */
    label: string;
    /** Attach a specific message the viewer received from this person. */
    messageId?: string | null;
};

const props = withDefaults(defineProps<Props>(), {
    messageId: null,
});

const open = defineModel<boolean>('open', { default: false });

const DETAILS_MAX_LENGTH = 1000;

const reasonId = useId();
const detailsId = useId();

const form = useForm<{
    reason: ReportReason | '';
    details: string;
    message_id: string | null;
}>({
    reason: '',
    details: '',
    message_id: null,
});

const remaining = computed(() => DETAILS_MAX_LENGTH - form.details.length);

watch(open, (isOpen) => {
    if (!isOpen) {
        form.reset();
        form.clearErrors();
    }
});

function submit(): void {
    if (form.reason === '') {
        form.setError('reason', 'Choose a reason for your report.');

        return;
    }

    form.transform((data) => ({
        reason: data.reason,
        details: data.details.trim() === '' ? null : data.details.trim(),
        message_id: props.messageId,
    })).post(report.url(props.userId), {
        preserveScroll: true,
        preserveState: true,
        // Reporting changes nothing on the page, so ask only for validation
        // errors and leave everything already loaded exactly as it is.
        only: ['errors'],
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
                    <DialogTitle>
                        Report {{ personReference(label) }}
                    </DialogTitle>
                    <DialogDescription>
                        Reports are confidential and reviewed by our team. The
                        person you report is not told who reported them.
                    </DialogDescription>
                </DialogHeader>

                <p
                    v-if="messageId"
                    class="rounded-md border bg-muted/50 px-3 py-2 text-sm text-muted-foreground"
                >
                    The message you selected will be attached to this report.
                </p>

                <div class="grid gap-2">
                    <Label :for="reasonId">Reason</Label>
                    <Select
                        v-model="form.reason"
                        @update:model-value="form.clearErrors('reason')"
                    >
                        <SelectTrigger
                            :id="reasonId"
                            class="w-full"
                            :aria-invalid="
                                form.errors.reason ? true : undefined
                            "
                        >
                            <SelectValue placeholder="Choose a reason" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="option in REPORT_REASONS"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="form.errors.reason" />
                </div>

                <div class="grid gap-2">
                    <div class="flex items-center justify-between gap-2">
                        <Label :for="detailsId">
                            Details
                            <span class="font-normal text-muted-foreground">
                                (optional)
                            </span>
                        </Label>
                        <span
                            class="text-xs text-muted-foreground tabular-nums"
                            :class="{ 'text-destructive': remaining < 0 }"
                            aria-hidden="true"
                        >
                            {{ form.details.length }}/{{ DETAILS_MAX_LENGTH }}
                        </span>
                    </div>
                    <Textarea
                        :id="detailsId"
                        v-model="form.details"
                        rows="4"
                        :maxlength="DETAILS_MAX_LENGTH"
                        placeholder="Tell us what happened. Please don't include passwords or payment details."
                        class="max-h-48 min-h-24"
                        :aria-invalid="form.errors.details ? true : undefined"
                    />
                    <InputError :message="form.errors.details" />
                    <InputError :message="form.errors.message_id" />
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
                        variant="destructive"
                        :disabled="form.processing"
                    >
                        <Spinner v-if="form.processing" />
                        Send report
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
