<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { FlaskConical, Plus, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import { humanize } from '@/components/discovery/format';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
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
import { Spinner } from '@/components/ui/spinner';
import AdminLayout from '@/layouts/admin/Layout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard as adminDashboard } from '@/routes/admin';
import {
    edit as editSettings,
    update as updateSettings,
} from '@/routes/admin/settings';
import type { AdminSettings } from '@/types/admin';

type Props = {
    settings: AdminSettings;
    payment_provider: string;
    model_version: string;
};

const props = defineProps<Props>();

defineOptions({
    layout: [
        [
            AppLayout,
            {
                breadcrumbs: [
                    {
                        title: 'Admin',
                        href: adminDashboard(),
                    },
                    {
                        title: 'Settings',
                        href: editSettings(),
                    },
                ],
            },
        ],
        AdminLayout,
    ],
});

// Limits enforced by the server (UpdateSettingsRequest).
const MIN_PRICE_MINOR = 50;
const MAX_PRICE_MINOR = 100_000;
const MAX_CURRENCIES = 20;
const VERSION_MAX_LENGTH = 40;

function minorToDecimal(minor: number): string {
    return (minor / 100).toFixed(2);
}

const form = useForm({
    unlock_price_minor: props.settings.unlock_price_minor,
    unlock_currency: props.settings.unlock_currency,
    supported_currencies: [...props.settings.supported_currencies],
    terms_version: props.settings.terms_version,
    privacy_version: props.settings.privacy_version,
    consent_policy_version: props.settings.consent_policy_version,
});

// Validation messages can be keyed by array index ("supported_currencies.1").
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

// --- Price: edited as a decimal amount, stored in minor units -----------------

const price = ref<string | number>(
    minorToDecimal(props.settings.unlock_price_minor),
);

function parsePrice(): number | null {
    const text = String(price.value).trim().replace(',', '.');

    if (!/^\d+(\.\d{1,2})?$/.test(text)) {
        return null;
    }

    const minor = Math.round(Number(text) * 100);

    return minor >= MIN_PRICE_MINOR && minor <= MAX_PRICE_MINOR ? minor : null;
}

// --- Supported currencies: a chip input of ISO 4217 codes ---------------------

const currencyInput = ref<string | number>('');
const currencyError = ref('');

function addCurrency(): boolean {
    const code = String(currencyInput.value).trim().toUpperCase();

    if (code === '') {
        return true;
    }

    if (!/^[A-Z]{3}$/.test(code)) {
        currencyError.value =
            'Enter a three-letter currency code, for example EUR.';

        return false;
    }

    if (form.supported_currencies.includes(code)) {
        currencyError.value = `${code} is already in the list.`;

        return false;
    }

    if (form.supported_currencies.length >= MAX_CURRENCIES) {
        currencyError.value = `You can list at most ${MAX_CURRENCIES} currencies.`;

        return false;
    }

    form.supported_currencies.push(code);
    form.clearErrors('supported_currencies');
    currencyInput.value = '';
    currencyError.value = '';

    return true;
}

function removeCurrency(code: string): void {
    form.supported_currencies = form.supported_currencies.filter(
        (currency) => currency !== code,
    );
    currencyError.value = '';
}

function onCurrencyKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' || event.key === ',' || event.key === ' ') {
        event.preventDefault();
        addCurrency();
    }
}

const currencyMessages = computed(() => {
    const messages = Object.entries(errors.value)
        .filter(([key]) => key.startsWith('supported_currencies'))
        .map(([, message]) => message)
        .filter((message): message is string => Boolean(message));

    return [...new Set(messages)];
});

// --- Saving ---------------------------------------------------------------------

function submit(): void {
    form.clearErrors();

    // A code still sitting in the text box is part of what the admin meant.
    if (!addCurrency()) {
        return;
    }

    const minor = parsePrice();

    if (minor === null) {
        form.setError(
            'unlock_price_minor',
            `Enter an amount between ${minorToDecimal(MIN_PRICE_MINOR)} and ${minorToDecimal(MAX_PRICE_MINOR)}, with at most two decimals.`,
        );

        return;
    }

    form.unlock_price_minor = minor;

    form.put(updateSettings.url(), {
        preserveScroll: true,
        onSuccess: () => {
            price.value = minorToDecimal(form.unlock_price_minor);
        },
    });
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <Head title="Settings · Admin" />

        <PageHeader
            title="Settings"
            description="Pricing and the published versions of the legal documents. Changes apply immediately and are recorded in the audit log."
        />

        <form
            class="flex max-w-3xl flex-col gap-6"
            novalidate
            @submit.prevent="submit"
        >
            <section
                aria-labelledby="pricing-heading"
                class="space-y-5 rounded-xl border bg-card p-5 shadow-xs"
            >
                <div class="space-y-1">
                    <h2 id="pricing-heading" class="font-medium">
                        Unlock pricing
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        The one-time price a member pays to unlock a profile.
                        Payments that were already started keep their price.
                    </p>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="grid content-start gap-2">
                        <Label for="unlock-price">Unlock price</Label>
                        <div class="relative">
                            <Input
                                id="unlock-price"
                                v-model="price"
                                type="text"
                                inputmode="decimal"
                                autocomplete="off"
                                required
                                class="pr-14 tabular-nums"
                                aria-describedby="unlock-price-hint"
                                :aria-invalid="
                                    errors.unlock_price_minor ? true : undefined
                                "
                                @input="form.clearErrors('unlock_price_minor')"
                            />
                            <span
                                class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-sm text-muted-foreground"
                                aria-hidden="true"
                            >
                                {{ form.unlock_currency }}
                            </span>
                        </div>
                        <p
                            id="unlock-price-hint"
                            class="text-xs text-muted-foreground"
                        >
                            Between {{ minorToDecimal(MIN_PRICE_MINOR) }} and
                            {{ minorToDecimal(MAX_PRICE_MINOR) }}, in the
                            default currency.
                        </p>
                        <InputError :message="errors.unlock_price_minor" />
                    </div>

                    <div class="grid content-start gap-2">
                        <Label for="unlock-currency">Default currency</Label>
                        <Select
                            v-model="form.unlock_currency"
                            @update:model-value="
                                form.clearErrors('unlock_currency')
                            "
                        >
                            <SelectTrigger
                                id="unlock-currency"
                                class="w-full"
                                :aria-invalid="
                                    errors.unlock_currency ? true : undefined
                                "
                            >
                                <SelectValue placeholder="Choose a currency" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="currency in form.supported_currencies"
                                    :key="currency"
                                    :value="currency"
                                >
                                    {{ currency }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p class="text-xs text-muted-foreground">
                            Must be one of the supported currencies.
                        </p>
                        <InputError :message="errors.unlock_currency" />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="currency-input">Supported currencies</Label>

                    <ul
                        v-if="form.supported_currencies.length > 0"
                        class="flex flex-wrap gap-2"
                        aria-label="Supported currencies"
                    >
                        <li
                            v-for="currency in form.supported_currencies"
                            :key="currency"
                            class="inline-flex items-center gap-1 rounded-full border bg-background py-1 pr-1 pl-3 text-sm font-medium"
                        >
                            {{ currency }}
                            <span
                                v-if="currency === form.unlock_currency"
                                class="mr-2 text-xs font-normal text-muted-foreground"
                            >
                                default
                            </span>
                            <button
                                v-else
                                type="button"
                                class="flex size-5 items-center justify-center rounded-full text-muted-foreground outline-none hover:bg-accent hover:text-accent-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                :aria-label="`Remove ${currency}`"
                                @click="removeCurrency(currency)"
                            >
                                <X class="size-3.5" aria-hidden="true" />
                            </button>
                        </li>
                    </ul>

                    <div class="flex max-w-xs gap-2">
                        <Input
                            id="currency-input"
                            v-model="currencyInput"
                            type="text"
                            maxlength="3"
                            autocomplete="off"
                            autocapitalize="characters"
                            spellcheck="false"
                            placeholder="EUR"
                            class="uppercase placeholder:normal-case"
                            aria-describedby="currency-hint"
                            :aria-invalid="
                                currencyError || currencyMessages.length > 0
                                    ? true
                                    : undefined
                            "
                            @keydown="onCurrencyKeydown"
                            @input="currencyError = ''"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            @click="addCurrency"
                        >
                            <Plus aria-hidden="true" />
                            Add
                        </Button>
                    </div>
                    <p id="currency-hint" class="text-xs text-muted-foreground">
                        Three-letter ISO codes, up to {{ MAX_CURRENCIES }}. To
                        remove the default currency, choose another default
                        first.
                    </p>
                    <div aria-live="polite">
                        <InputError :message="currencyError" />
                        <InputError
                            v-for="message in currencyMessages"
                            :key="message"
                            :message="message"
                        />
                    </div>
                </div>
            </section>

            <section
                aria-labelledby="legal-heading"
                class="space-y-5 rounded-xl border bg-card p-5 shadow-xs"
            >
                <div class="space-y-1">
                    <h2 id="legal-heading" class="font-medium">
                        Policy versions
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        The identifier of the currently published version of
                        each document. The biometric consent version is stored
                        with every consent a member gives.
                    </p>
                </div>

                <div class="grid gap-5 sm:grid-cols-3">
                    <div class="grid content-start gap-2">
                        <Label for="terms-version">Terms of service</Label>
                        <Input
                            id="terms-version"
                            v-model="form.terms_version"
                            type="text"
                            required
                            :maxlength="VERSION_MAX_LENGTH"
                            autocomplete="off"
                            :aria-invalid="
                                errors.terms_version ? true : undefined
                            "
                        />
                        <InputError :message="errors.terms_version" />
                    </div>

                    <div class="grid content-start gap-2">
                        <Label for="privacy-version">Privacy policy</Label>
                        <Input
                            id="privacy-version"
                            v-model="form.privacy_version"
                            type="text"
                            required
                            :maxlength="VERSION_MAX_LENGTH"
                            autocomplete="off"
                            :aria-invalid="
                                errors.privacy_version ? true : undefined
                            "
                        />
                        <InputError :message="errors.privacy_version" />
                    </div>

                    <div class="grid content-start gap-2">
                        <Label for="consent-version">
                            Biometric consent policy
                        </Label>
                        <Input
                            id="consent-version"
                            v-model="form.consent_policy_version"
                            type="text"
                            required
                            :maxlength="VERSION_MAX_LENGTH"
                            autocomplete="off"
                            :aria-invalid="
                                errors.consent_policy_version ? true : undefined
                            "
                        />
                        <InputError :message="errors.consent_policy_version" />
                    </div>
                </div>
            </section>

            <div class="flex items-center gap-4">
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    Save settings
                </Button>
                <p
                    v-if="form.isDirty && !form.processing"
                    class="text-sm text-muted-foreground"
                >
                    You have unsaved changes.
                </p>
            </div>
        </form>

        <section
            aria-labelledby="environment-heading"
            class="max-w-3xl space-y-4 rounded-xl border bg-muted/40 p-5"
        >
            <div class="space-y-1">
                <h2 id="environment-heading" class="font-medium">
                    Environment
                </h2>
                <p class="text-sm text-muted-foreground">
                    Read-only. These values come from the server configuration
                    and can only be changed by deploying new configuration.
                </p>
            </div>

            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div class="space-y-1">
                    <dt class="text-muted-foreground">Payment provider</dt>
                    <dd class="flex flex-wrap items-center gap-2 font-medium">
                        {{ humanize(payment_provider) }}
                        <span
                            v-if="payment_provider === 'sandbox'"
                            class="inline-flex items-center gap-1 rounded-full border border-amber-400 bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-900 dark:border-amber-400/40 dark:bg-amber-500/10 dark:text-amber-100"
                        >
                            <FlaskConical class="size-3" aria-hidden="true" />
                            Test mode — no real money
                        </span>
                    </dd>
                </div>
                <div class="space-y-1">
                    <dt class="text-muted-foreground">
                        Face embedding model version
                    </dt>
                    <dd class="font-mono text-sm font-medium break-all">
                        {{ model_version }}
                    </dd>
                </div>
            </dl>
        </section>
    </div>
</template>
