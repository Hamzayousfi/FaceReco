<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CircleAlert, UserRoundX } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import SwitchField from '@/components/profile/SwitchField.vue';
import VisibilityFields from '@/components/profile/VisibilityFields.vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { edit, update } from '@/routes/privacy';
import { unblock } from '@/routes/users';
import type {
    BlockedUser,
    PrivacyFormData,
    PrivacyPageProps,
} from '@/types/account';

const props = defineProps<PrivacyPageProps>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Privacy settings',
                href: edit(),
            },
        ],
    },
});

const form = useForm<PrivacyFormData>({
    is_discoverable: props.settings.is_discoverable,
    hide_viewed: props.settings.hide_viewed,
    accepts_messages: props.settings.accepts_messages,
    photo_visibility: props.settings.photo_visibility ?? 'unlocked',
    field_visibility: { ...props.settings.field_visibility },
});

const errorCount = computed(() => Object.keys(form.errors).length);

function save(): void {
    form.submit(update(), {
        preserveScroll: true,
    });
}

const userToUnblock = ref<BlockedUser | null>(null);
const unblockDialogOpen = ref(false);
const unblockingId = ref<string | null>(null);

function askToUnblock(user: BlockedUser): void {
    userToUnblock.value = user;
    unblockDialogOpen.value = true;
}

function confirmUnblock(): void {
    const user = userToUnblock.value;

    if (!user) {
        return;
    }

    unblockingId.value = user.user_id;

    router.delete(unblock.url(user.user_id), {
        preserveScroll: true,
        onFinish: () => {
            unblockingId.value = null;
            userToUnblock.value = null;
        },
    });
}

function formatDate(value: string | null): string | null {
    if (!value) {
        return null;
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? null
        : date.toLocaleDateString(undefined, {
              year: 'numeric',
              month: 'short',
              day: 'numeric',
          });
}
</script>

<template>
    <div class="flex flex-col space-y-12">
        <Head title="Privacy settings" />

        <h1 class="sr-only">Privacy settings</h1>

        <div class="flex flex-col space-y-6">
            <Heading
                variant="small"
                title="Privacy"
                description="Control whether you can be found and what other members can see"
            />

            <form class="space-y-8" @submit.prevent="save">
                <Alert v-if="errorCount > 0" variant="destructive">
                    <CircleAlert aria-hidden="true" />
                    <AlertTitle>Your settings were not saved</AlertTitle>
                    <AlertDescription>
                        Please fix the highlighted
                        {{ errorCount === 1 ? 'setting' : 'settings' }} and save
                        again.
                    </AlertDescription>
                </Alert>

                <section class="space-y-6" aria-labelledby="privacy-discovery">
                    <h3 id="privacy-discovery" class="text-sm font-medium">
                        Discovery
                    </h3>

                    <SwitchField
                        id="is_discoverable"
                        v-model="form.is_discoverable"
                        label="Let other members find me"
                        description="When this is off you are removed from everyone’s matches and matching is paused for you too. Your face data is kept until you withdraw consent."
                        :error="form.errors.is_discoverable"
                    />

                    <SwitchField
                        id="hide_viewed"
                        v-model="form.hide_viewed"
                        label="Hide matches I have already viewed"
                        description="Profiles you have opened are left out of your matches list."
                        :error="form.errors.hide_viewed"
                    />

                    <SwitchField
                        id="privacy_accepts_messages"
                        v-model="form.accepts_messages"
                        label="Accept in-app messages"
                        description="When this is off, nobody can start a new conversation with you."
                        :error="form.errors.accepts_messages"
                    />
                </section>

                <Separator />

                <section class="space-y-6" aria-labelledby="privacy-visibility">
                    <h3 id="privacy-visibility" class="text-sm font-medium">
                        Visibility
                    </h3>
                    <VisibilityFields
                        v-model:photo-visibility="form.photo_visibility"
                        v-model:field-visibility="form.field_visibility"
                        id-prefix="privacy"
                        :visibility-fields="options.visibility_fields"
                        :field-visibility-options="
                            options.field_visibility_options
                        "
                        :photo-visibility-options="
                            options.photo_visibility_options
                        "
                        :errors="form.errors"
                    />
                </section>

                <div class="flex items-center gap-4">
                    <Button
                        type="submit"
                        :disabled="form.processing"
                        data-test="update-privacy-button"
                    >
                        <Spinner v-if="form.processing" />
                        Save
                    </Button>
                    <p
                        v-if="form.isDirty && !form.processing"
                        class="text-sm text-muted-foreground"
                    >
                        You have unsaved changes.
                    </p>
                </div>
            </form>
        </div>

        <section class="space-y-6" aria-label="Blocked people">
            <Heading
                variant="small"
                title="Blocked people"
                description="People you block cannot appear in your matches or start a conversation with you"
            />

            <EmptyState
                v-if="blocked_users.length === 0"
                title="You have not blocked anyone"
                description="If someone bothers you, you can block them from their profile or from a conversation."
                class="py-8"
            >
                <template #icon>
                    <UserRoundX />
                </template>
            </EmptyState>

            <ul v-else class="divide-y rounded-lg border">
                <li
                    v-for="user in blocked_users"
                    :key="user.user_id"
                    class="flex flex-wrap items-center justify-between gap-3 p-4"
                >
                    <div class="min-w-0">
                        <p class="truncate font-medium">{{ user.label }}</p>
                        <p
                            v-if="formatDate(user.blocked_at)"
                            class="text-sm text-muted-foreground"
                        >
                            Blocked on {{ formatDate(user.blocked_at) }}
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="unblockingId === user.user_id"
                        data-test="unblock-button"
                        @click="askToUnblock(user)"
                    >
                        <Spinner v-if="unblockingId === user.user_id" />
                        Unblock
                        <span class="sr-only">{{ user.label }}</span>
                    </Button>
                </li>
            </ul>
        </section>

        <ConfirmDialog
            v-model:open="unblockDialogOpen"
            :title="`Unblock ${userToUnblock?.label ?? 'this person'}?`"
            description="They may appear in your matches again, and you may appear in theirs. You can block them again at any time."
            confirm-label="Unblock"
            @confirm="confirmUnblock"
        />
    </div>
</template>
