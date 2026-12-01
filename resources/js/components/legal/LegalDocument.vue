<script setup lang="ts">
import { TriangleAlert } from '@lucide/vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

export type LegalSectionLink = {
    id: string;
    title: string;
};

type Props = {
    title: string;
    summary: string;
    sections: LegalSectionLink[];
};

defineProps<Props>();
</script>

<template>
    <div class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6 sm:py-14">
        <Alert
            class="border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-400/40 dark:bg-amber-500/10 dark:text-amber-100"
        >
            <TriangleAlert aria-hidden="true" />
            <AlertTitle>Template text: not yet legally reviewed</AlertTitle>
            <AlertDescription class="text-amber-900 dark:text-amber-100/90">
                This document is a template that describes how FaceMatch works.
                It must be reviewed and completed by qualified legal counsel
                (including the operator’s legal name, contact details, governing
                law and effective date) before the service is launched.
            </AlertDescription>
        </Alert>

        <header class="mt-8 max-w-3xl">
            <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                {{ title }}
            </h1>
            <p class="mt-3 text-lg text-muted-foreground">{{ summary }}</p>
        </header>

        <div
            class="mt-10 grid gap-10 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-16"
        >
            <nav
                aria-label="On this page"
                class="lg:sticky lg:top-6 lg:self-start"
            >
                <h2 class="text-sm font-medium">On this page</h2>
                <ol class="mt-3 grid gap-2 text-sm text-muted-foreground">
                    <li v-for="(section, index) in sections" :key="section.id">
                        <a
                            :href="`#${section.id}`"
                            class="rounded-sm underline-offset-4 outline-none hover:text-foreground hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        >
                            {{ index + 1 }}. {{ section.title }}
                        </a>
                    </li>
                </ol>
            </nav>

            <article class="legal-document grid max-w-3xl gap-10">
                <slot />
            </article>
        </div>
    </div>
</template>
