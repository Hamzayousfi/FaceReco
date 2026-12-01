<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Ban, EllipsisVertical, Flag, UserRound } from '@lucide/vue';
import type { HTMLAttributes } from 'vue';
import { ref } from 'vue';
import BlockUserDialog from '@/components/discovery/BlockUserDialog.vue';
import { personReference } from '@/components/discovery/format';
import ReportUserDialog from '@/components/discovery/ReportUserDialog.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { show as showMatch } from '@/routes/matches';

type Props = {
    userId: string;
    /** How the other person appears to the viewer (never more than they share). */
    label: string;
    /** Adds a "View profile" entry (for places that are not the profile itself). */
    showProfileLink?: boolean;
    /** "overlay" keeps the trigger legible on top of a photo. */
    variant?: 'ghost' | 'outline' | 'overlay';
    class?: HTMLAttributes['class'];
};

const props = withDefaults(defineProps<Props>(), {
    showProfileLink: false,
    variant: 'ghost',
});

const blockOpen = ref(false);
const reportOpen = ref(false);
</script>

<template>
    <div :class="cn('inline-flex', props.class)">
        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    type="button"
                    size="icon-sm"
                    :variant="variant === 'overlay' ? 'outline' : variant"
                    :class="
                        variant === 'overlay'
                            ? 'rounded-full border-border/60 bg-background/85 shadow-sm backdrop-blur hover:bg-background dark:bg-background/85 dark:hover:bg-background'
                            : ''
                    "
                    :aria-label="`More actions for ${personReference(label)}`"
                >
                    <EllipsisVertical aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-44">
                <template v-if="showProfileLink">
                    <DropdownMenuItem as-child>
                        <Link :href="showMatch(userId)" class="cursor-pointer">
                            <UserRound aria-hidden="true" />
                            View profile
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                </template>
                <DropdownMenuItem @select="reportOpen = true">
                    <Flag aria-hidden="true" />
                    Report
                </DropdownMenuItem>
                <DropdownMenuItem
                    variant="destructive"
                    @select="blockOpen = true"
                >
                    <Ban aria-hidden="true" />
                    Block
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>

        <BlockUserDialog
            v-model:open="blockOpen"
            :user-id="userId"
            :label="label"
        />
        <ReportUserDialog
            v-model:open="reportOpen"
            :user-id="userId"
            :label="label"
        />
    </div>
</template>
