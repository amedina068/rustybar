<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';

defineOptions({ inheritAttrs: false });

const model = defineModel<string | number | null>();

defineProps<{
    options: { value: string | number | null; label: string }[];
    label?: string;
    id?: string;
    name?: string;
    disabled?: boolean;
}>();
</script>

<template>
    <div :class="['relative', $attrs.class]">
        <select
            :id="id"
            v-model="model"
            :name="name"
            :disabled="disabled"
            :aria-label="label"
            class="h-9 w-full appearance-none rounded-md border border-input bg-transparent py-1 pr-8 pl-3 text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50 dark:bg-input/30"
        >
            <option
                v-for="option in options"
                :key="String(option.value)"
                :value="option.value"
                class="bg-popover text-popover-foreground"
            >
                {{ option.label }}
            </option>
        </select>
        <ChevronDown
            class="pointer-events-none absolute top-1/2 right-2.5 size-4 -translate-y-1/2 text-muted-foreground"
        />
    </div>
</template>
