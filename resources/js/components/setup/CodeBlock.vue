<script setup lang="ts">
import CopyButton from '@/components/common/CopyButton.vue';

defineProps<{
    code: string;
    language?: string;
}>();
</script>

<template>
    <div class="overflow-hidden rounded-lg border bg-muted/50 dark:bg-muted/30">
        <div
            class="flex items-center justify-between border-b py-0.5 pr-1 pl-3 text-xs text-muted-foreground"
        >
            <span class="font-mono">{{ language ?? 'text' }}</span>
            <CopyButton :value="code" label="Copy the code" />
        </div>
        <pre
            class="overflow-x-auto p-3 font-mono text-[13px] leading-relaxed text-foreground"
        ><code>{{ code }}</code></pre>
    </div>
</template>
