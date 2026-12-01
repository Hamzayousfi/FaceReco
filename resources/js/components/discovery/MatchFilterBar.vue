<script setup lang="ts">
import { Info, X } from '@lucide/vue';
import { computed, ref, useId, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import type { CountryOption, MatchFilters, MatchSort } from '@/types/discovery';

type Props = {
    filters: MatchFilters;
    countries: CountryOption[];
    /** Server-side validation messages keyed by query parameter. */
    errors?: Partial<Record<string, string>>;
    busy?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    errors: () => ({}),
    busy: false,
});

const emit = defineEmits<{
    change: [filters: MatchFilters];
}>();

const MIN_AGE = 18;
const MAX_AGE = 120;
const ALL_COUNTRIES = 'all';

const sortId = useId();
const countryId = useId();
const minAgeId = useId();
const maxAgeId = useId();
const hideViewedId = useId();
const ageHintId = useId();

const sort = ref<MatchSort>(props.filters.sort);
const country = ref<string>(props.filters.country ?? ALL_COUNTRIES);
const minAge = ref<string | number>(props.filters.min_age ?? '');
const maxAge = ref<string | number>(props.filters.max_age ?? '');
const hideViewed = ref<boolean>(props.filters.hide_viewed);
const ageError = ref('');

// The server is the source of truth: follow it after every visit.
watch(
    () => props.filters,
    (filters) => {
        sort.value = filters.sort;
        country.value = filters.country ?? ALL_COUNTRIES;
        minAge.value = filters.min_age ?? '';
        maxAge.value = filters.max_age ?? '';
        hideViewed.value = filters.hide_viewed;
        ageError.value = '';
    },
);

// Keep the selected country selectable even if it has no visible matches left.
const countryOptions = computed<CountryOption[]>(() => {
    const selected = props.filters.country;

    if (
        selected === null ||
        props.countries.some((option) => option.code === selected)
    ) {
        return props.countries;
    }

    return [...props.countries, { code: selected, name: selected }];
});

const hasActiveFilters = computed(
    () =>
        props.filters.country !== null ||
        props.filters.min_age !== null ||
        props.filters.max_age !== null ||
        props.filters.hide_viewed ||
        props.filters.sort !== 'similarity',
);

function parseAge(value: string | number): number | null | undefined {
    if (value === '' || value === null) {
        return null;
    }

    const age = Number(value);

    if (!Number.isInteger(age) || age < MIN_AGE || age > MAX_AGE) {
        return undefined;
    }

    return age;
}

function apply(): void {
    const min = parseAge(minAge.value);
    const max = parseAge(maxAge.value);

    if (min === undefined || max === undefined) {
        ageError.value = `Enter whole ages between ${MIN_AGE} and ${MAX_AGE}.`;

        return;
    }

    if (min !== null && max !== null && min > max) {
        ageError.value =
            'The minimum age cannot be higher than the maximum age.';

        return;
    }

    ageError.value = '';

    submit({
        sort: sort.value,
        country: country.value === ALL_COUNTRIES ? null : country.value,
        min_age: min,
        max_age: max,
        hide_viewed: hideViewed.value,
    });
}

function clear(): void {
    submit({
        sort: 'similarity',
        country: null,
        min_age: null,
        max_age: null,
        hide_viewed: false,
    });
}

// Pressing Enter in an age field fires both "change" and "submit"; only the
// first of two identical requests needs to go out.
let pendingKey: string | null = null;

function submit(filters: MatchFilters): void {
    const key = JSON.stringify(filters);

    if (key === pendingKey) {
        return;
    }

    pendingKey = key;
    window.setTimeout(() => {
        pendingKey = null;
    }, 250);

    emit('change', filters);
}

const ageMessage = computed(
    () => ageError.value || props.errors.min_age || props.errors.max_age || '',
);
</script>

<template>
    <form
        class="rounded-2xl border bg-card p-4 shadow-xs"
        aria-label="Filter and sort matches"
        :aria-busy="busy"
        novalidate
        @submit.prevent="apply"
    >
        <div
            class="grid grid-cols-2 gap-x-3 gap-y-4 md:grid-cols-4 xl:grid-cols-[repeat(4,minmax(0,1fr))_auto] xl:items-end"
        >
            <div class="col-span-2 grid gap-2 md:col-span-1">
                <Label :for="sortId">Sort by</Label>
                <Select v-model="sort" @update:model-value="apply">
                    <SelectTrigger :id="sortId" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="similarity">
                            Most similar
                        </SelectItem>
                        <SelectItem value="newest">Newest</SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <div class="col-span-2 grid gap-2 md:col-span-1">
                <Label :for="countryId">Country</Label>
                <Select v-model="country" @update:model-value="apply">
                    <SelectTrigger
                        :id="countryId"
                        class="w-full"
                        :aria-invalid="errors.country ? true : undefined"
                    >
                        <SelectValue placeholder="All countries" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="ALL_COUNTRIES">
                            All countries
                        </SelectItem>
                        <SelectItem
                            v-for="option in countryOptions"
                            :key="option.code"
                            :value="option.code"
                        >
                            {{ option.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <div class="grid gap-2">
                <Label :for="minAgeId">Min age</Label>
                <Input
                    :id="minAgeId"
                    v-model="minAge"
                    type="number"
                    inputmode="numeric"
                    :min="MIN_AGE"
                    :max="MAX_AGE"
                    step="1"
                    placeholder="18"
                    :aria-describedby="ageHintId"
                    :aria-invalid="ageMessage ? true : undefined"
                    @change="apply"
                />
            </div>

            <div class="grid gap-2">
                <Label :for="maxAgeId">Max age</Label>
                <Input
                    :id="maxAgeId"
                    v-model="maxAge"
                    type="number"
                    inputmode="numeric"
                    :min="MIN_AGE"
                    :max="MAX_AGE"
                    step="1"
                    placeholder="Any"
                    :aria-describedby="ageHintId"
                    :aria-invalid="ageMessage ? true : undefined"
                    @change="apply"
                />
            </div>

            <Button
                v-if="hasActiveFilters"
                type="button"
                variant="ghost"
                class="col-span-2 justify-self-start md:col-span-4 xl:col-span-1 xl:justify-self-end"
                :disabled="busy"
                @click="clear"
            >
                <X aria-hidden="true" />
                Clear filters
            </Button>
        </div>

        <div
            class="mt-4 flex flex-col gap-3 border-t pt-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex items-center gap-3">
                <Switch
                    :id="hideViewedId"
                    v-model="hideViewed"
                    @update:model-value="apply"
                />
                <Label :for="hideViewedId" class="leading-snug font-normal">
                    Hide profiles I've already viewed
                </Label>
            </div>

            <p
                :id="ageHintId"
                class="flex items-start gap-1.5 text-xs text-muted-foreground sm:max-w-sm sm:text-right"
            >
                <Info class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                <span>
                    Age filters only find people who choose to show their age.
                </span>
            </p>
        </div>

        <div class="mt-2 space-y-1" aria-live="polite">
            <InputError :message="ageMessage" />
            <InputError :message="errors.country" />
            <InputError :message="errors.sort" />
        </div>

        <!-- Lets Enter inside an age field apply the filters. -->
        <button type="submit" class="sr-only" tabindex="-1">
            Apply filters
        </button>
    </form>
</template>
