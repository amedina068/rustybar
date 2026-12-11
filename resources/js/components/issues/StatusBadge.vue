<script setup lang="ts">
import type { IssueStatus } from '@/types/rustybar';

defineProps<{ status: IssueStatus; regression?: boolean }>();
</script>

<template>
    <span class="inline-flex flex-wrap items-center gap-1.5">
        <span
            v-if="status === 'resolved'"
            class="inline-flex items-center rounded-sm border border-emerald-600/30 bg-emerald-500/10 px-1.5 py-px text-xs font-medium text-emerald-700 dark:text-emerald-400"
            >Resolved</span
        >
        <span
            v-else-if="status === 'muted'"
            class="inline-flex items-center rounded-sm border border-transparent bg-muted px-1.5 py-px text-xs font-medium text-muted-foreground"
            >Muted</span
        >
        <span
            v-else
            class="inline-flex items-center rounded-sm border border-border px-1.5 py-px text-xs font-medium text-foreground"
            >Unresolved</span
        >
        <span
            v-if="regression && status === 'unresolved'"
            class="inline-flex items-center rounded-sm border border-red-600/30 bg-red-500/10 px-1.5 py-px text-xs font-medium text-red-600 dark:text-red-400"
            >Regression</span
        >
    </span>
</template>
