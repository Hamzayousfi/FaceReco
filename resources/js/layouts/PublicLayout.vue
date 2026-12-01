<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { dashboard, home, login, register } from '@/routes';
import { privacy, terms } from '@/routes/legal';

/**
 * Chrome for the public pages (landing page, terms, privacy policy).
 * Works for signed-out visitors: `auth.user` may be null here.
 */
withDefaults(
    defineProps<{
        canRegister?: boolean;
    }>(),
    {
        canRegister: true,
    },
);

const page = usePage();
const isSignedIn = computed(() => page.props.auth.user !== null);
const year = new Date().getFullYear();
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background text-foreground">
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-background focus:px-3 focus:py-2 focus:text-sm focus:shadow-md focus:ring-2 focus:ring-ring"
        >
            Skip to content
        </a>

        <header class="border-b">
            <div
                class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-3 px-4 sm:px-6"
            >
                <Link
                    :href="home()"
                    class="flex items-center gap-2 rounded-md font-semibold outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <span
                        class="flex size-8 items-center justify-center rounded-md bg-primary text-primary-foreground"
                    >
                        <AppLogoIcon class="size-5" />
                    </span>
                    <span>FaceMatch</span>
                </Link>

                <nav
                    class="flex items-center gap-1 sm:gap-2"
                    aria-label="Account"
                >
                    <Button v-if="isSignedIn" as-child size="sm">
                        <Link :href="dashboard()">Dashboard</Link>
                    </Button>
                    <template v-else>
                        <Button as-child variant="ghost" size="sm">
                            <Link :href="login()">Log in</Link>
                        </Button>
                        <Button v-if="canRegister" as-child size="sm">
                            <Link :href="register()">Get started</Link>
                        </Button>
                    </template>
                </nav>
            </div>
        </header>

        <main id="main-content" class="flex-1">
            <slot />
        </main>

        <footer class="border-t">
            <div
                class="mx-auto flex w-full max-w-6xl flex-col gap-4 px-4 py-8 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between sm:px-6"
            >
                <p>
                    &copy; {{ year }} FaceMatch. For adults aged 18 and over.
                    Opt-in only.
                </p>
                <nav aria-label="Legal">
                    <ul class="flex flex-wrap gap-x-6 gap-y-2">
                        <li>
                            <Link
                                :href="terms()"
                                class="rounded-sm underline-offset-4 outline-none hover:text-foreground hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            >
                                Terms of service
                            </Link>
                        </li>
                        <li>
                            <Link
                                :href="privacy()"
                                class="rounded-sm underline-offset-4 outline-none hover:text-foreground hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            >
                                Privacy policy
                            </Link>
                        </li>
                    </ul>
                </nav>
            </div>
        </footer>
    </div>
</template>
