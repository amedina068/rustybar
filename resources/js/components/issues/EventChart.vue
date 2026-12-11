<script setup lang="ts">
import { computed, ref } from 'vue';

import { formatNumber } from '@/lib/format';
import type { ChartPoint } from '@/types/rustybar';

const props = defineProps<{ hours: ChartPoint[]; days: ChartPoint[] }>();

const range = ref<'24h' | '14d'>('24h');
const points = computed(() =>
    range.value === '24h' ? props.hours : props.days,
);
const max = computed(() =>
    Math.max(1, ...points.value.map((point) => point.count)),
);
const total = computed(() =>
    points.value.reduce((sum, point) => sum + point.count, 0),
);
const hovered = ref<number | null>(null);
const active = computed(() =>
    hovered.value === null ? null : points.value[hovered.value],
);

function label(point: ChartPoint): string {
    if (range.value === '24h') {
        return point.time.slice(11, 16) + ' UTC';
    }

    return new Date(point.time + 'T00:00:00Z').toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    });
}
</script>

<template>
    <section class="rounded-xl border bg-card p-4 shadow-sm">
        <div class="mb-3 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <h3 class="text-sm font-medium">Events</h3>
                <p
                    class="font-mono text-xs text-muted-foreground"
                    aria-live="polite"
                >
                    <template v-if="active"
                        >{{ formatNumber(active.count) }} at
                        {{ label(active) }}</template
                    >
                    <template v-else
                        >{{ formatNumber(total) }} in
                        {{ range === '24h' ? '24 hours' : '14 days' }}</template
                    >
                </p>
            </div>
            <div
                class="inline-flex rounded-md border p-0.5 text-xs"
                role="group"
                aria-label="Chart range"
            >
                <button
                    v-for="option in ['24h', '14d'] as const"
                    :key="option"
                    type="button"
                    :aria-pressed="range === option"
                    :class="[
                        'rounded-sm px-2 py-0.5 font-mono transition-colors',
                        range === option
                            ? 'bg-muted text-foreground'
                            : 'text-muted-foreground hover:text-foreground',
                    ]"
                    @click="range = option"
                >
                    {{ option }}
                </button>
            </div>
        </div>
        <div class="flex h-20 items-end gap-px" @mouseleave="hovered = null">
            <div
                v-for="(point, index) in points"
                :key="point.time"
                class="flex h-full flex-1 items-end"
                @mouseenter="hovered = index"
            >
                <div
                    :class="[
                        'w-full rounded-t-[2px] transition-colors',
                        point.count === 0
                            ? 'h-px bg-border'
                            : hovered === index
                              ? 'bg-foreground'
                              : 'bg-foreground/45',
                    ]"
                    :style="
                        point.count === 0
                            ? undefined
                            : {
                                  height:
                                      Math.max(3, (point.count / max) * 100) +
                                      '%',
                              }
                    "
                >
                    <span class="sr-only"
                        >{{ label(point) }}: {{ point.count }}</span
                    >
                </div>
            </div>
        </div>
        <div
            class="mt-1.5 flex justify-between font-mono text-[11px] text-muted-foreground"
        >
            <span>{{ points.length ? label(points[0]) : '' }}</span>
            <span>{{
                points.length ? label(points[points.length - 1]) : ''
            }}</span>
        </div>
    </section>
</template>
