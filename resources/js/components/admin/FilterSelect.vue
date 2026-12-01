<script setup lang="ts">
import { computed, useId } from 'vue';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type Option = {
    value: string;
    label: string;
};

type Props = {
    label: string;
    options: Option[];
    /** Text of the entry that clears the filter. */
    allLabel?: string;
};

withDefaults(defineProps<Props>(), {
    allLabel: 'All',
});

/** The selected value; an empty string means "no filter". */
const model = defineModel<string>({ default: '' });

// Select items cannot have an empty value, so "all" gets a stand-in.
const ALL = '__all__';

const id = useId();

const selected = computed<string>({
    get: () => (model.value === '' ? ALL : model.value),
    set: (value) => {
        model.value = value === ALL ? '' : value;
    },
});
</script>

<template>
    <div class="grid gap-2">
        <Label :for="id">{{ label }}</Label>
        <Select v-model="selected">
            <SelectTrigger :id="id" class="w-full min-w-40 sm:w-48">
                <SelectValue :placeholder="allLabel" />
            </SelectTrigger>
            <SelectContent>
                <SelectItem :value="ALL">{{ allLabel }}</SelectItem>
                <SelectItem
                    v-for="option in options"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </SelectItem>
            </SelectContent>
        </Select>
    </div>
</template>
