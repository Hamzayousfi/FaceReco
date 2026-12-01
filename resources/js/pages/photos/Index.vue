<script setup lang="ts">
import { Head, Link, router, useForm, usePoll } from '@inertiajs/vue3';
import {
    Camera,
    CircleAlert,
    Clock,
    ImageOff,
    ImagePlus,
    Images,
    RefreshCw,
    Star,
    Sun,
    Trash2,
    Upload,
    UserRound,
    X,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import InputError from '@/components/InputError.vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { show as showConsent } from '@/routes/consent';
import { destroy, index, primary, retry, store } from '@/routes/photos';
import type {
    MemberPhoto,
    PhotoStatus,
    PhotosPageProps,
} from '@/types/account';

const props = defineProps<PhotosPageProps>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'My photos',
                href: index(),
            },
        ],
    },
});

const ACCEPTED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

const statusLabels: Record<PhotoStatus, string> = {
    pending: 'Waiting to be analysed',
    processing: 'Analysing',
    processed: 'Ready',
    rejected: 'Not usable',
    failed: 'Analysis failed',
};

type Tip = {
    icon: LucideIcon;
    title: string;
    description: string;
};

const tips: Tip[] = [
    {
        icon: UserRound,
        title: 'One face: yours',
        description:
            'Only you in the photo. Group photos and photos of other people are rejected.',
    },
    {
        icon: Camera,
        title: 'Face the camera',
        description:
            'Look straight ahead with your whole face visible. No sunglasses, masks or heavy filters.',
    },
    {
        icon: Sun,
        title: 'Good, even light',
        description:
            'Avoid strong shadows and blur. A sharp photo gives better matches.',
    },
];

// --- Upload -----------------------------------------------------------

const form = useForm<{ photo: File | null }>({
    photo: null,
});

const fileInput = useTemplateRef<HTMLInputElement>('fileInput');
const isDragging = ref(false);
const clientError = ref<string | null>(null);
const previewUrl = ref<string | null>(null);

const maxBytes = computed(() => props.limits.max_kilobytes * 1024);
const maxSizeLabel = computed(() => formatBytes(maxBytes.value));
const limitReached = computed(
    () => props.photos.length >= props.limits.max_photos,
);
const uploadError = computed(() => clientError.value ?? form.errors.photo);
const uploadPercentage = computed(() =>
    Math.round(form.progress?.percentage ?? 0),
);

function formatBytes(bytes: number): string {
    if (bytes >= 1024 * 1024) {
        const megabytes = bytes / (1024 * 1024);

        return `${Number.isInteger(megabytes) ? megabytes : megabytes.toFixed(1)} MB`;
    }

    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

function clearPreview(): void {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
        previewUrl.value = null;
    }
}

function clearSelection(): void {
    clearPreview();
    form.reset();
    clientError.value = null;

    if (fileInput.value) {
        fileInput.value.value = '';
    }
}

function selectFile(file: File | undefined): void {
    form.clearErrors();
    clientError.value = null;
    clearPreview();
    form.photo = null;

    if (!file) {
        return;
    }

    // Friendly early checks only: the server validates the real file content.
    if (!ACCEPTED_TYPES.includes(file.type)) {
        clientError.value = 'Please choose a JPEG, PNG or WebP image.';

        return;
    }

    if (file.size > maxBytes.value) {
        clientError.value = `This file is ${formatBytes(file.size)}. The maximum size is ${maxSizeLabel.value}.`;

        return;
    }

    form.photo = file;
    previewUrl.value = URL.createObjectURL(file);
}

function onFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;

    selectFile(input.files?.[0]);
}

function onDrop(event: DragEvent): void {
    isDragging.value = false;

    if (limitReached.value || form.processing) {
        return;
    }

    selectFile(event.dataTransfer?.files?.[0]);
}

function upload(): void {
    if (!form.photo) {
        return;
    }

    form.submit(store(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => clearSelection(),
    });
}

onBeforeUnmount(clearPreview);

// --- Photo actions ----------------------------------------------------

const busyPhotoId = ref<string | null>(null);
const brokenImages = ref<Set<string>>(new Set());
const photoToDelete = ref<MemberPhoto | null>(null);
const deleteDialogOpen = ref(false);

function runPhotoAction(
    photo: MemberPhoto,
    visit: (options: { preserveScroll: true; onFinish: () => void }) => void,
): void {
    busyPhotoId.value = photo.id;

    visit({
        preserveScroll: true,
        onFinish: () => {
            busyPhotoId.value = null;
        },
    });
}

function makePrimary(photo: MemberPhoto): void {
    runPhotoAction(photo, (options) =>
        router.post(primary.url(photo.id), {}, options),
    );
}

function retryPhoto(photo: MemberPhoto): void {
    runPhotoAction(photo, (options) =>
        router.post(retry.url(photo.id), {}, options),
    );
}

function askToDelete(photo: MemberPhoto): void {
    photoToDelete.value = photo;
    deleteDialogOpen.value = true;
}

function confirmDelete(): void {
    const photo = photoToDelete.value;

    if (!photo) {
        return;
    }

    runPhotoAction(photo, (options) =>
        router.delete(destroy.url(photo.id), {
            ...options,
            onFinish: () => {
                options.onFinish();
                photoToDelete.value = null;
            },
        }),
    );
}

function isInFlight(photo: MemberPhoto): boolean {
    return photo.status === 'pending' || photo.status === 'processing';
}

function markImageBroken(photo: MemberPhoto): void {
    brokenImages.value = new Set(brokenImages.value).add(photo.id);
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

function photoAlt(photo: MemberPhoto): string {
    const date = formatDate(photo.created_at);
    const base = photo.is_primary ? 'Your matching photo' : 'Your photo';

    return date ? `${base}, uploaded on ${date}` : base;
}

// --- Polling while photos are being analysed --------------------------

/** Stop asking after about two minutes so the page never polls forever. */
const MAX_POLLS = 40;
const POLL_INTERVAL = 3000;

const pollCount = ref(0);
const pollingTimedOut = ref(false);
/** Without consent, pending photos wait for it instead of being analysed. */
const hasInFlight = computed(
    () => props.consent_granted && props.photos.some(isInFlight),
);
const awaitingConsent = computed(
    () => !props.consent_granted && props.photos.some(isInFlight),
);

const { start, stop } = usePoll(
    POLL_INTERVAL,
    {
        only: ['photos'],
        onFinish: () => {
            pollCount.value += 1;

            if (pollCount.value >= MAX_POLLS) {
                stop();
                pollingTimedOut.value = hasInFlight.value;
            }
        },
    },
    { autoStart: false },
);

function startPolling(): void {
    pollCount.value = 0;
    pollingTimedOut.value = false;
    start();
}

function syncPolling(): void {
    if (hasInFlight.value) {
        startPolling();
    } else {
        stop();
        pollingTimedOut.value = false;
    }
}

onMounted(syncPolling);
watch(hasInFlight, syncPolling);
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <Head title="My photos" />

        <PageHeader
            title="My photos"
            description="Upload a photo of yourself and choose which one is used to find your matches. Photos are stored privately."
        >
            <template #actions>
                <p
                    class="text-sm text-muted-foreground tabular-nums"
                    data-test="photo-count"
                >
                    {{ photos.length }} of {{ limits.max_photos }} photos
                </p>
            </template>
        </PageHeader>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <!-- Upload -->
            <section
                class="rounded-xl border bg-card p-5 text-card-foreground sm:p-6"
                aria-labelledby="upload-heading"
            >
                <h2 id="upload-heading" class="text-lg font-medium">
                    Upload a photo
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Uploading needs your biometric consent. If you have not
                    given it yet, you will be taken to the
                    <Link
                        :href="showConsent()"
                        class="font-medium text-foreground underline underline-offset-4"
                        >consent page</Link
                    >
                    first.
                </p>

                <form class="mt-5 grid gap-4" @submit.prevent="upload">
                    <div
                        @dragenter.prevent="isDragging = true"
                        @dragover.prevent="isDragging = true"
                        @dragleave.prevent="isDragging = false"
                        @drop.prevent="onDrop"
                    >
                        <input
                            id="photo"
                            ref="fileInput"
                            type="file"
                            name="photo"
                            class="peer sr-only"
                            accept="image/jpeg,image/png,image/webp"
                            :disabled="limitReached || form.processing"
                            :aria-invalid="uploadError ? true : undefined"
                            aria-describedby="photo-requirements photo-error"
                            @change="onFileChange"
                        />
                        <label
                            for="photo"
                            class="flex cursor-pointer flex-col items-center justify-center gap-3 rounded-lg border-2 border-dashed px-4 py-8 text-center transition-colors peer-focus-visible:border-ring peer-focus-visible:ring-[3px] peer-focus-visible:ring-ring/50 peer-disabled:cursor-not-allowed peer-disabled:opacity-60"
                            :class="
                                isDragging
                                    ? 'border-primary bg-accent'
                                    : 'hover:bg-accent/50'
                            "
                            data-test="photo-dropzone"
                        >
                            <span
                                class="flex size-11 items-center justify-center rounded-full bg-muted text-muted-foreground"
                                aria-hidden="true"
                            >
                                <ImagePlus class="size-5" />
                            </span>
                            <span class="text-sm">
                                <span class="font-medium">Choose a photo</span>
                                <span class="hidden sm:inline">
                                    or drag and drop it here</span
                                >
                            </span>
                            <span
                                id="photo-requirements"
                                class="text-xs text-muted-foreground"
                            >
                                JPEG, PNG or WebP, up to {{ maxSizeLabel }}, at
                                least {{ limits.min_dimension }} pixels on each
                                side.
                            </span>
                        </label>
                    </div>

                    <p
                        v-if="limitReached"
                        class="text-sm text-muted-foreground"
                        data-test="photo-limit-reached"
                    >
                        You have reached the limit of
                        {{ limits.max_photos }} photos. Delete one to upload
                        another.
                    </p>

                    <InputError id="photo-error" :message="uploadError" />

                    <!-- Selected file -->
                    <div
                        v-if="form.photo"
                        class="flex flex-col gap-4 rounded-lg border p-3 sm:flex-row sm:items-center"
                    >
                        <img
                            v-if="previewUrl"
                            :src="previewUrl"
                            alt="Preview of the photo you selected"
                            class="size-20 shrink-0 rounded-md object-cover"
                        />
                        <div class="min-w-0 flex-1 space-y-2">
                            <p class="truncate text-sm font-medium">
                                {{ form.photo.name }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ formatBytes(form.photo.size) }}
                            </p>
                            <div v-if="form.processing" class="space-y-1">
                                <Progress
                                    :model-value="uploadPercentage"
                                    aria-label="Upload progress"
                                />
                                <p
                                    class="text-xs text-muted-foreground tabular-nums"
                                    role="status"
                                >
                                    Uploading… {{ uploadPercentage }}%
                                </p>
                            </div>
                        </div>
                        <div class="flex shrink-0 gap-2">
                            <Button
                                type="submit"
                                :disabled="form.processing"
                                data-test="upload-photo-button"
                            >
                                <Spinner v-if="form.processing" />
                                <Upload v-else aria-hidden="true" />
                                Upload
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                :disabled="form.processing"
                                @click="clearSelection"
                            >
                                <X aria-hidden="true" />
                                <span class="sr-only"
                                    >Remove selected photo</span
                                >
                            </Button>
                        </div>
                    </div>
                </form>
            </section>

            <!-- Tips -->
            <aside
                class="rounded-xl border p-5 sm:p-6"
                aria-labelledby="tips-heading"
            >
                <h2 id="tips-heading" class="text-sm font-medium">
                    Tips for a good photo
                </h2>
                <ul class="mt-4 grid gap-4">
                    <li v-for="tip in tips" :key="tip.title" class="flex gap-3">
                        <component
                            :is="tip.icon"
                            class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <div class="space-y-0.5">
                            <p class="text-sm font-medium">{{ tip.title }}</p>
                            <p class="text-sm text-muted-foreground">
                                {{ tip.description }}
                            </p>
                        </div>
                    </li>
                </ul>
            </aside>
        </div>

        <!-- Processing notices -->
        <Alert v-if="awaitingConsent" data-test="photo-awaiting-consent">
            <Clock aria-hidden="true" />
            <AlertTitle>Waiting for your consent</AlertTitle>
            <AlertDescription>
                <p>
                    Your photos are stored privately but will not be analysed
                    until you give
                    <Link
                        :href="showConsent()"
                        class="font-medium text-foreground underline underline-offset-4"
                        >biometric consent</Link
                    >.
                </p>
            </AlertDescription>
        </Alert>
        <Alert v-else-if="pollingTimedOut" data-test="photo-processing-slow">
            <Clock aria-hidden="true" />
            <AlertTitle>This is taking longer than usual</AlertTitle>
            <AlertDescription>
                <p>
                    Photos are only analysed while your
                    <Link
                        :href="showConsent()"
                        class="font-medium text-foreground underline underline-offset-4"
                        >biometric consent</Link
                    >
                    is active. If it is, analysis may simply be busy.
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="mt-2"
                    @click="startPolling"
                >
                    <RefreshCw aria-hidden="true" />
                    Check again
                </Button>
            </AlertDescription>
        </Alert>
        <p
            v-else-if="hasInFlight"
            class="flex items-center gap-2 text-sm text-muted-foreground"
            role="status"
            data-test="photo-processing"
        >
            <Spinner />
            Analysing your photo. This page updates by itself.
        </p>

        <!-- Photos -->
        <section aria-labelledby="photos-heading">
            <h2 id="photos-heading" class="sr-only">Your photos</h2>

            <EmptyState
                v-if="photos.length === 0 && !form.processing"
                title="No photos yet"
                description="Upload a clear, front-facing photo of yourself to start finding people who look like you."
            >
                <template #icon>
                    <Images />
                </template>
            </EmptyState>

            <ul
                v-else
                class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
            >
                <!-- Placeholder while the upload request is in progress -->
                <li
                    v-if="form.processing"
                    class="overflow-hidden rounded-xl border"
                    aria-hidden="true"
                >
                    <Skeleton class="aspect-square w-full rounded-none" />
                    <div class="space-y-2 p-4">
                        <Skeleton class="h-5 w-24" />
                        <Skeleton class="h-4 w-32" />
                    </div>
                </li>

                <li
                    v-for="photo in photos"
                    :key="photo.id"
                    class="flex flex-col overflow-hidden rounded-xl border bg-card text-card-foreground"
                    :class="{ 'ring-2 ring-primary': photo.is_primary }"
                    :data-test="`photo-${photo.status}`"
                >
                    <div class="relative aspect-square bg-muted">
                        <img
                            v-if="photo.url && !brokenImages.has(photo.id)"
                            :src="photo.url"
                            :alt="photoAlt(photo)"
                            class="size-full object-cover"
                            loading="lazy"
                            decoding="async"
                            @error="markImageBroken(photo)"
                        />
                        <div
                            v-else
                            class="flex size-full flex-col items-center justify-center gap-2 text-muted-foreground"
                        >
                            <ImageOff class="size-6" aria-hidden="true" />
                            <span class="text-xs">Preview unavailable</span>
                        </div>

                        <!-- Processing state -->
                        <div
                            v-if="isInFlight(photo)"
                            class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-background/70 backdrop-blur-[2px]"
                        >
                            <Skeleton
                                class="absolute inset-0 rounded-none bg-primary/5"
                            />
                            <Spinner class="relative size-5" />
                            <span class="relative text-sm font-medium">
                                {{ statusLabels[photo.status] }}
                            </span>
                        </div>

                        <Badge
                            v-if="photo.is_primary"
                            class="absolute top-2 left-2"
                            data-test="matching-photo-badge"
                        >
                            <Star aria-hidden="true" />
                            Matching photo
                        </Badge>
                    </div>

                    <div class="flex flex-1 flex-col gap-3 p-4">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <StatusBadge
                                :status="photo.status"
                                :label="statusLabels[photo.status]"
                            />
                            <span
                                v-if="formatDate(photo.created_at)"
                                class="text-xs text-muted-foreground"
                            >
                                {{ formatDate(photo.created_at) }}
                            </span>
                        </div>

                        <p
                            v-if="
                                photo.failure_message &&
                                (photo.status === 'rejected' ||
                                    photo.status === 'failed')
                            "
                            class="flex items-start gap-2 text-sm text-red-700 dark:text-red-300"
                        >
                            <CircleAlert
                                class="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span>{{ photo.failure_message }}</span>
                        </p>
                        <p
                            v-else-if="
                                photo.is_primary && photo.status === 'processed'
                            "
                            class="text-sm text-muted-foreground"
                        >
                            This photo is used to find your matches.
                        </p>

                        <div class="mt-auto flex flex-wrap gap-2 pt-1">
                            <Button
                                v-if="
                                    photo.status === 'processed' &&
                                    !photo.is_primary
                                "
                                type="button"
                                variant="outline"
                                size="sm"
                                :disabled="busyPhotoId !== null"
                                data-test="make-primary-button"
                                @click="makePrimary(photo)"
                            >
                                <Spinner v-if="busyPhotoId === photo.id" />
                                <Star v-else aria-hidden="true" />
                                Use for matching
                            </Button>
                            <Button
                                v-if="photo.status === 'failed'"
                                type="button"
                                variant="outline"
                                size="sm"
                                :disabled="busyPhotoId !== null"
                                data-test="retry-photo-button"
                                @click="retryPhoto(photo)"
                            >
                                <Spinner v-if="busyPhotoId === photo.id" />
                                <RefreshCw v-else aria-hidden="true" />
                                Try again
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="ml-auto text-red-700 hover:text-red-700 dark:text-red-300 dark:hover:text-red-300"
                                :disabled="busyPhotoId !== null"
                                data-test="delete-photo-button"
                                @click="askToDelete(photo)"
                            >
                                <Trash2 aria-hidden="true" />
                                Delete
                                <span class="sr-only">{{
                                    photoAlt(photo)
                                }}</span>
                            </Button>
                        </div>
                    </div>
                </li>
            </ul>
        </section>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete this photo?"
            :description="
                photoToDelete?.is_primary
                    ? 'This is your matching photo. It and the face data created from it will be permanently deleted. If you have another usable photo it will be used for matching instead; otherwise matching stops until you upload a new one.'
                    : 'The photo and the face data created from it will be permanently deleted. This cannot be undone.'
            "
            confirm-label="Delete photo"
            destructive
            @confirm="confirmDelete"
        />
    </div>
</template>
