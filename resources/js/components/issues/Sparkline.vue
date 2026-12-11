<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        values: number[];
        width?: number;
        height?: number;
        label?: string;
    }>(),
    { width: 96, height: 24, label: 'Events in the last 24 hours' },
);

const max = computed(() => Math.max(1, ...props.values));
const total = computed(() =>
    props.values.reduce((sum, value) => sum + value, 0),
);
const barWidth = computed(() => props.width / Math.max(1, props.values.length));

function barHeight(value: number): number {
    return value === 0 ? 0 : Math.max(2, (value / max.value) * props.height);
}
</script>

<template>
    <svg
        :width="width"
        :height="height"
        :viewBox="`0 0 ${width} ${height}`"
        role="img"
        :aria-label="`${label}: ${total}`"
        class="block shrink-0 overflow-visible"
    >
        <line
            :x1="0"
            :x2="width"
            :y1="height - 0.5"
            :y2="height - 0.5"
            class="stroke-border"
            stroke-width="1"
        />
        <rect
            v-for="(value, index) in values"
            :key="index"
            :x="index * barWidth + 0.5"
            :width="Math.max(1, barWidth - 1)"
            :y="height - barHeight(value)"
            :height="barHeight(value)"
            rx="0.5"
            class="fill-foreground/55"
        />
    </svg>
</template>
