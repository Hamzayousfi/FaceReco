<script setup lang="ts">
import { computed } from 'vue';
import FormField from '@/components/profile/FormField.vue';
import SwitchField from '@/components/profile/SwitchField.vue';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    contactMethodNeedsValue,
    useDiscoveryProfileFormContext,
} from '@/composables/useDiscoveryProfileForm';
import type { ContactMethod } from '@/types/account';

const { form, options } = useDiscoveryProfileFormContext();

const needsValue = computed(() => contactMethodNeedsValue(form.contact_method));

const contactValueField = computed(() => {
    switch (form.contact_method) {
        case 'email':
            return {
                label: 'Contact email',
                type: 'email',
                placeholder: 'you@example.com',
                autocomplete: 'email',
            };
        case 'phone':
            return {
                label: 'Phone number',
                type: 'tel',
                placeholder: 'Include your country code',
                autocomplete: 'tel',
            };
        case 'instagram':
            return {
                label: 'Instagram handle',
                type: 'text',
                placeholder: '@yourhandle',
                autocomplete: 'off',
            };
        case 'telegram':
            return {
                label: 'Telegram username',
                type: 'text',
                placeholder: '@yourusername',
                autocomplete: 'off',
            };
        default:
            return {
                label: 'Contact details',
                type: 'text',
                placeholder: 'How should people reach you?',
                autocomplete: 'off',
            };
    }
});

function isContactMethod(value: unknown): value is ContactMethod {
    return (
        typeof value === 'string' &&
        options.contact_methods.some((option) => option.value === value)
    );
}

function onContactMethodChange(value: unknown): void {
    form.contact_method = isContactMethod(value) ? value : null;
}
</script>

<template>
    <div class="grid gap-6">
        <FormField
            id="contact_method"
            label="Preferred contact method"
            hint="Contact details are only ever shown according to the visibility you choose for “Contact details”."
            optional
            :error="form.errors.contact_method"
            v-slot="{ describedBy, invalid }"
        >
            <Select
                :model-value="form.contact_method ?? undefined"
                name="contact_method"
                @update:model-value="onContactMethodChange"
            >
                <SelectTrigger
                    id="contact_method"
                    class="w-full"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                >
                    <SelectValue
                        placeholder="Choose how people can reach you"
                    />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="option in options.contact_methods"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </FormField>

        <FormField
            v-if="needsValue"
            id="contact_value"
            :label="contactValueField.label"
            :error="form.errors.contact_value"
            v-slot="{ describedBy, invalid }"
        >
            <Input
                id="contact_value"
                v-model="form.contact_value"
                name="contact_value"
                :type="contactValueField.type"
                :placeholder="contactValueField.placeholder"
                :autocomplete="contactValueField.autocomplete"
                required
                maxlength="120"
                :aria-invalid="invalid"
                :aria-describedby="describedBy"
            />
        </FormField>

        <SwitchField
            id="accepts_messages"
            v-model="form.accepts_messages"
            label="Accept in-app messages"
            description="When this is on, members who have unlocked your profile can start a conversation with you inside FaceMatch. You can block or report anyone."
            :error="form.errors.accepts_messages"
        />
    </div>
</template>
