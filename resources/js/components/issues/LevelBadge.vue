<script setup lang="ts">
import { computed } from 'vue';

import type { Level } from '@/types/rustybar';

const props = defineProps<{ level: Level | string; compact?: boolean }>();

const styles: Record<string, string> = {
    fatal: 'text-red-700 bg-red-700/10 border-red-700/30 dark:text-red-400',
    error: 'text-red-600 bg-red-500/10 border-red-600/30 dark:text-red-400',
    warning:
        'text-amber-700 bg-amber-500/10 border-amber-600/30 dark:text-amber-400',
    info: 'text-blue-600 bg-blue-500/10 border-blue-600/30 dark:text-blue-400',
    debug: 'text-neutral-600 bg-neutral-500/10 border-neutral-500/30 dark:text-neutral-400',
};

const dots: Record<string, string> = {
    fatal: 'bg-red-700 dark:bg-red-400',
    error: 'bg-red-600 dark:bg-red-400',
    warning: 'bg-amber-600 dark:bg-amber-400',
    info: 'bg-blue-600 dark:bg-blue-400',
    debug: 'bg-neutral-500',
};

const style = computed(() => styles[props.level] ?? styles.debug);
</script>

<template>
    <span
        :class="[
            'inline-flex shrink-0 items-center gap-1.5 rounded-sm border px-1.5 py-px font-mono text-[11px] leading-4 font-medium',
            style,
        ]"
    >
        <span
            :class="['size-1.5 rounded-full', dots[level] ?? dots.debug]"
            aria-hidden="true"
        />
        <span :class="compact ? 'sr-only sm:not-sr-only' : ''">{{
            level
        }}</span>
    </span>
</template>
