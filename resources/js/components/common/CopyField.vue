<script setup lang="ts">
import CopyButton from '@/components/common/CopyButton.vue';

defineProps<{ value: string; label?: string; muted?: boolean }>();
</script>

<template>
    <div
        :class="[
            'flex min-w-0 items-center gap-1 rounded-md border bg-muted/40 py-0.5 pr-0.5 pl-2.5',
            muted ? 'opacity-60' : '',
        ]"
    >
        <code
            class="min-w-0 flex-1 truncate font-mono text-[13px]"
            :title="value"
            >{{ value }}</code
        >
        <CopyButton :value="value" :label="label ? `Copy ${label}` : 'Copy'" />
    </div>
</template>
