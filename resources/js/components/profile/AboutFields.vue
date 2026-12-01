<script setup lang="ts">
import { computed } from 'vue';
import FormField from '@/components/profile/FormField.vue';
import NativeSelect from '@/components/profile/NativeSelect.vue';
import { Input } from '@/components/ui/input';
import { useDiscoveryProfileFormContext } from '@/composables/useDiscoveryProfileForm';

const { form, options } = useDiscoveryProfileFormContext();

/** Latest birth date that makes someone 18 today (server re-checks). */
const latestBirthDate = computed(() => {
    const date = new Date();
    date.setFullYear(date.getFullYear() - 18);

    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
});

function onUsernameInput(value: string | number): void {
    form.username = String(value)
        .toLowerCase()
        .replace(/[^a-z0-9_]/g, '');
}
</script>

<template>
    <div class="grid gap-6">
        <FormField
            id="display_name"
            label="Display name"
            hint="The name other members see, if you allow it. 2 to 60 characters."
            :error="form.errors.display_name"
            v-slot="{ describedBy, invalid }"
        >
            <Input
                id="display_name"
                v-model="form.display_name"
                name="display_name"
                type="text"
                required
                minlength="2"
                maxlength="60"
                autocomplete="nickname"
                :aria-invalid="invalid"
                :aria-describedby="describedBy"
            />
        </FormField>

        <FormField
            id="username"
            label="Username"
            hint="3 to 30 characters: lowercase letters, numbers and underscores."
            :error="form.errors.username"
            v-slot="{ describedBy, invalid }"
        >
            <Input
                id="username"
                :model-value="form.username"
                name="username"
                type="text"
                required
                minlength="3"
                maxlength="30"
                pattern="[a-z0-9_]+"
                autocomplete="username"
                autocapitalize="none"
                autocorrect="off"
                spellcheck="false"
                :aria-invalid="invalid"
                :aria-describedby="describedBy"
                @update:model-value="onUsernameInput"
            />
        </FormField>

        <FormField
            id="date_of_birth"
            label="Date of birth"
            hint="You must be 18 or older. Your date of birth is never shown to anyone. Other members only see your age, and only if you allow it in your visibility settings."
            :error="form.errors.date_of_birth"
            v-slot="{ describedBy, invalid }"
        >
            <Input
                id="date_of_birth"
                v-model="form.date_of_birth"
                name="date_of_birth"
                type="date"
                required
                min="1900-01-02"
                :max="latestBirthDate"
                autocomplete="bday"
                class="dark:scheme-dark"
                :aria-invalid="invalid"
                :aria-describedby="describedBy"
            />
        </FormField>

        <FormField
            id="gender"
            label="Gender"
            optional
            hint="Describe it in your own words, or leave it empty."
            :error="form.errors.gender"
            v-slot="{ describedBy, invalid }"
        >
            <Input
                id="gender"
                v-model="form.gender"
                name="gender"
                type="text"
                maxlength="30"
                list="gender-suggestions"
                autocomplete="sex"
                :aria-invalid="invalid"
                :aria-describedby="describedBy"
            />
            <datalist id="gender-suggestions">
                <option value="Woman" />
                <option value="Man" />
                <option value="Non-binary" />
            </datalist>
        </FormField>

        <div class="grid gap-6 sm:grid-cols-2">
            <FormField
                id="country"
                label="Country"
                :error="form.errors.country"
                v-slot="{ describedBy, invalid }"
            >
                <NativeSelect
                    id="country"
                    v-model="form.country"
                    name="country"
                    required
                    autocomplete="country"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                >
                    <option value="" disabled>Select a country</option>
                    <option
                        v-for="country in options.countries"
                        :key="country.code"
                        :value="country.code"
                    >
                        {{ country.name }}
                    </option>
                </NativeSelect>
            </FormField>

            <FormField
                id="city"
                label="City"
                optional
                :error="form.errors.city"
                v-slot="{ describedBy, invalid }"
            >
                <Input
                    id="city"
                    v-model="form.city"
                    name="city"
                    type="text"
                    maxlength="80"
                    autocomplete="address-level2"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>
        </div>
    </div>
</template>
