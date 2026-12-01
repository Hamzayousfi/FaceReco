<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { personReference } from '@/components/discovery/format';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import { block } from '@/routes/users';

type Props = {
    userId: string;
    /** How the other person appears to the viewer (never more than they share). */
    label: string;
};

const props = defineProps<Props>();

const open = defineModel<boolean>('open', { default: false });

function blockUser(): void {
    // The server answers with a redirect to the matches list and a toast.
    router.post(block.url(props.userId));
}
</script>

<template>
    <ConfirmDialog
        v-model:open="open"
        :title="`Block ${personReference(label)}?`"
        confirm-label="Block"
        destructive
        @confirm="blockUser"
    >
        You will no longer appear in each other's matches and you won't be able
        to message each other. They are not told that you blocked them. You can
        remove the block at any time from your privacy settings.
    </ConfirmDialog>
</template>
