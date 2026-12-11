<script setup lang="ts">
import { computed } from 'vue';

import { stringify } from '@/lib/format';

const props = defineProps<{
    data: Record<string, unknown> | [string, unknown][] | null | undefined;
}>();

const rows = computed<[string, unknown][]>(() => {
    if (!props.data) {
        return [];
    }

    return Array.isArray(props.data) ? props.data : Object.entries(props.data);
});

function display(value: unknown): string {
    return typeof value === 'object' && value !== null
        ? JSON.stringify(value, null, 2)
        : stringify(value);
}
</script>

<template>
    <dl v-if="rows.length" class="divide-y text-[13px]">
        <div
            v-for="([key, value], index) in rows"
            :key="`${key}-${index}`"
            class="grid gap-x-4 gap-y-0.5 py-1.5 sm:grid-cols-[minmax(7rem,12rem)_minmax(0,1fr)]"
        >
            <dt class="truncate font-mono text-muted-foreground" :title="key">
                {{ key }}
            </dt>
            <dd
                :class="[
                    'min-w-0 font-mono break-words whitespace-pre-wrap',
                    value === '[Filtered]'
                        ? 'text-muted-foreground italic'
                        : '',
                ]"
                v-text="display(value)"
            />
        </div>
    </dl>
    <p v-else class="text-sm text-muted-foreground">No data.</p>
</template>
