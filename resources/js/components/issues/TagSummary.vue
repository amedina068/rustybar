<script setup lang="ts">
import { formatNumber } from '@/lib/format';
import type { TagSummary } from '@/types/rustybar';

defineProps<{ tags: TagSummary[] }>();

function percent(share: number): string {
    const value = share * 100;

    return value < 1 ? '<1%' : `${Math.round(value)}%`;
}
</script>

<template>
    <section
        class="min-w-0 rounded-xl border bg-card shadow-sm"
        aria-labelledby="tags-title"
    >
        <header class="border-b px-4 py-3">
            <h2 id="tags-title" class="text-sm font-medium">Tags</h2>
            <p class="text-xs text-muted-foreground">
                The top values in the last 5,000 events.
            </p>
        </header>
        <p v-if="!tags.length" class="px-4 py-6 text-sm text-muted-foreground">
            No tags.
        </p>
        <div v-else class="divide-y">
            <div v-for="tag in tags" :key="tag.key" class="px-4 py-3">
                <div class="mb-1.5 flex items-baseline justify-between gap-2">
                    <h3 class="font-mono text-xs font-medium break-all">
                        {{ tag.key }}
                    </h3>
                    <span class="font-mono text-[11px] text-muted-foreground">{{
                        formatNumber(tag.total)
                    }}</span>
                </div>
                <ul class="space-y-1">
                    <li
                        v-for="value in tag.values"
                        :key="value.value"
                        class="relative overflow-hidden rounded-sm"
                    >
                        <div
                            class="absolute inset-y-0 left-0 bg-foreground/8 dark:bg-foreground/12"
                            :style="{
                                width: Math.max(2, value.share * 100) + '%',
                            }"
                            aria-hidden="true"
                        />
                        <div
                            class="relative flex items-center justify-between gap-2 px-1.5 py-0.5 text-xs"
                        >
                            <span class="min-w-0 font-mono break-all">{{
                                value.value
                            }}</span>
                            <span
                                class="shrink-0 font-mono text-muted-foreground"
                                >{{ percent(value.share) }}</span
                            >
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>
