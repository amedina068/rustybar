<script setup lang="ts">
import { computed, ref } from 'vue';

import type { Breadcrumb } from '@/types/rustybar';

const props = defineProps<{
    breadcrumbs: Breadcrumb[];
    eventTime?: string | null;
}>();

const LIMIT = 12;
const expanded = ref(false);
const openData = ref<number | null>(null);

// The newest breadcrumbs are nearest to the error, so the list shows them
// first in time order with the oldest hidden.
const visible = computed(() => {
    const items = props.breadcrumbs.map((crumb, index) => ({ crumb, index }));

    return expanded.value ? items : items.slice(-LIMIT);
});

const dots: Record<string, string> = {
    fatal: 'bg-red-700',
    error: 'bg-red-600',
    warning: 'bg-amber-500',
    info: 'bg-foreground/40',
    debug: 'bg-foreground/25',
};

function time(iso: string | null): string {
    if (!iso) {
        return '';
    }

    return iso.slice(11, 23);
}

function offset(iso: string | null): string {
    if (!iso || !props.eventTime) {
        return '';
    }

    const ms = new Date(props.eventTime).getTime() - new Date(iso).getTime();

    if (!Number.isFinite(ms) || ms < 0) {
        return '';
    }

    return ms < 1000
        ? `-${ms}ms`
        : `-${(ms / 1000).toFixed(ms < 10000 ? 1 : 0)}s`;
}

function summary(crumb: Breadcrumb): string {
    if (crumb.message) {
        return crumb.message;
    }

    const data = crumb.data ?? {};

    if (typeof data.url === 'string') {
        const method = typeof data.method === 'string' ? data.method + ' ' : '';
        const status =
            data.status_code !== undefined ? ` [${data.status_code}]` : '';

        return `${method}${data.url}${status}`;
    }

    if (typeof data.to === 'string') {
        return `${typeof data.from === 'string' ? data.from + ' → ' : ''}${data.to}`;
    }

    return '';
}
</script>

<template>
    <section
        class="min-w-0 rounded-xl border bg-card shadow-sm"
        aria-labelledby="breadcrumbs-title"
    >
        <header
            class="flex items-center justify-between gap-2 border-b px-4 py-3"
        >
            <h2 id="breadcrumbs-title" class="text-sm font-medium">
                Breadcrumbs
                <span
                    class="font-mono text-xs font-normal text-muted-foreground"
                    >{{ breadcrumbs.length }}</span
                >
            </h2>
            <button
                v-if="breadcrumbs.length > LIMIT"
                type="button"
                class="text-xs text-muted-foreground hover:text-foreground"
                @click="expanded = !expanded"
            >
                {{
                    expanded
                        ? `Show the last ${LIMIT}`
                        : `Show all ${breadcrumbs.length}`
                }}
            </button>
        </header>
        <p
            v-if="!breadcrumbs.length"
            class="px-4 py-6 text-sm text-muted-foreground"
        >
            This event has no breadcrumbs.
        </p>
        <ol v-else class="relative px-4 py-3">
            <li
                v-for="{ crumb, index } in visible"
                :key="index"
                class="relative grid grid-cols-[1.25rem_1fr] gap-x-2 pb-3 last:pb-0"
            >
                <span class="relative flex justify-center" aria-hidden="true">
                    <span
                        class="absolute top-3 bottom-[-0.75rem] w-px bg-border"
                    />
                    <span
                        :class="[
                            'relative mt-1.5 size-2 rounded-full ring-2 ring-card',
                            dots[crumb.level] ?? dots.info,
                        ]"
                    />
                </span>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-baseline gap-x-2 text-xs">
                        <span class="font-mono font-medium">{{
                            crumb.category ?? crumb.type
                        }}</span>
                        <span
                            v-if="crumb.level !== 'info'"
                            class="font-mono text-muted-foreground"
                            >{{ crumb.level }}</span
                        >
                        <span
                            class="ml-auto font-mono text-muted-foreground"
                            :title="crumb.timestamp ?? ''"
                        >
                            {{ time(crumb.timestamp) }}
                            <span
                                v-if="offset(crumb.timestamp)"
                                class="opacity-70"
                                >({{ offset(crumb.timestamp) }})</span
                            >
                        </span>
                    </div>
                    <p
                        v-if="summary(crumb)"
                        class="mt-0.5 font-mono text-[12.5px] break-all"
                    >
                        {{ summary(crumb) }}
                    </p>
                    <button
                        v-if="crumb.data && Object.keys(crumb.data).length"
                        type="button"
                        class="mt-0.5 text-xs text-muted-foreground hover:text-foreground"
                        :aria-expanded="openData === index"
                        @click="openData = openData === index ? null : index"
                    >
                        {{ openData === index ? 'Hide data' : 'Data' }}
                    </button>
                    <pre
                        v-if="openData === index"
                        class="mt-1 overflow-x-auto rounded-md bg-muted/50 p-2 font-mono text-xs"
                        >{{ JSON.stringify(crumb.data, null, 2) }}</pre>
                </div>
            </li>
        </ol>
    </section>
</template>
