<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/discovery';

type Props = {
    /** A Laravel length-aware paginator as serialised for Inertia. */
    paginator: Omit<Paginated<unknown>, 'data'>;
    /** Plural noun used in the summary, e.g. "payments". */
    noun?: string;
    class?: HTMLAttributes['class'];
};

const props = withDefaults(defineProps<Props>(), {
    noun: 'results',
});

// Laravel wraps the numbered links with "Previous" and "Next" entries.
const pageLinks = computed(() => props.paginator.links.slice(1, -1));

const hasPages = computed(() => props.paginator.last_page > 1);
</script>

<template>
    <nav
        v-if="paginator.total > 0"
        :class="
            cn(
                'flex flex-col items-center gap-3 sm:flex-row sm:justify-between',
                props.class,
            )
        "
        aria-label="Pagination"
    >
        <p class="text-sm text-muted-foreground tabular-nums">
            Showing {{ paginator.from ?? 0 }}–{{ paginator.to ?? 0 }} of
            {{ paginator.total }} {{ noun }}
        </p>

        <div v-if="hasPages" class="flex items-center gap-1">
            <Button
                v-if="paginator.prev_page_url"
                as-child
                variant="outline"
                size="sm"
            >
                <Link :href="paginator.prev_page_url" rel="prev">
                    <ChevronLeft aria-hidden="true" />
                    Previous
                </Link>
            </Button>
            <Button v-else variant="outline" size="sm" disabled>
                <ChevronLeft aria-hidden="true" />
                Previous
            </Button>

            <ul class="hidden items-center gap-1 md:flex">
                <li v-for="(link, index) in pageLinks" :key="index">
                    <Button
                        v-if="link.url"
                        as-child
                        size="sm"
                        :variant="link.active ? 'default' : 'ghost'"
                        class="min-w-8 px-2 tabular-nums"
                    >
                        <Link
                            :href="link.url"
                            :aria-label="`Page ${link.label}`"
                            :aria-current="link.active ? 'page' : undefined"
                        >
                            {{ link.label }}
                        </Link>
                    </Button>
                    <span
                        v-else
                        class="px-1 text-sm text-muted-foreground"
                        aria-hidden="true"
                    >
                        …
                    </span>
                </li>
            </ul>

            <span
                class="px-2 text-sm text-muted-foreground tabular-nums md:hidden"
            >
                Page {{ paginator.current_page }} of {{ paginator.last_page }}
            </span>

            <Button
                v-if="paginator.next_page_url"
                as-child
                variant="outline"
                size="sm"
            >
                <Link :href="paginator.next_page_url" rel="next">
                    Next
                    <ChevronRight aria-hidden="true" />
                </Link>
            </Button>
            <Button v-else variant="outline" size="sm" disabled>
                Next
                <ChevronRight aria-hidden="true" />
            </Button>
        </div>
    </nav>
</template>
