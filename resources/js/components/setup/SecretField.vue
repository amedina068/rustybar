<script setup lang="ts">
import CopyButton from '@/components/common/CopyButton.vue';

defineProps<{
    label: string;
    value: string | null;
    hint?: string;
    missing?: string;
}>();
</script>

<template>
    <div class="grid gap-1.5">
        <div class="flex items-baseline justify-between gap-3">
            <span class="text-sm font-medium">{{ label }}</span>
            <span v-if="hint" class="text-xs text-muted-foreground">
                {{ hint }}
            </span>
        </div>
        <div
            v-if="value"
            class="flex items-center gap-1 rounded-lg border bg-muted/50 py-0.5 pr-0.5 pl-3 dark:bg-muted/30"
        >
            <code
                class="min-w-0 flex-1 truncate font-mono text-[13px]"
                :title="value"
                data-test="secret-value"
                >{{ value }}</code
            >
            <CopyButton :value="value" :label="`Copy the ${label}`" />
        </div>
        <p
            v-else
            class="rounded-lg border border-dashed px-3 py-2 text-sm text-muted-foreground"
        >
            {{ missing ?? 'Not available.' }}
        </p>
    </div>
</template>
