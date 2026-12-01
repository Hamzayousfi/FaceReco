<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { show as showUser } from '@/routes/admin/users';

type Props = {
    /** Null when the account has since been deleted. */
    person: { id: string; name: string; email?: string } | null;
    /** Link the name to the admin user detail page. */
    linked?: boolean;
};

withDefaults(defineProps<Props>(), {
    linked: true,
});
</script>

<template>
    <div class="min-w-0">
        <template v-if="person">
            <Link
                v-if="linked"
                :href="showUser(person.id)"
                class="block truncate rounded-sm font-medium underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                {{ person.name }}
            </Link>
            <span v-else class="block truncate font-medium">
                {{ person.name }}
            </span>
            <span
                v-if="person.email"
                class="block truncate text-xs text-muted-foreground"
            >
                {{ person.email }}
            </span>
        </template>
        <span v-else class="text-muted-foreground">Deleted account</span>
    </div>
</template>
