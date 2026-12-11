<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';

import { formatNumber } from '@/lib/format';

defineProps<{
    meta: {
        current_page: number;
        last_page: number;
        total: number;
        from?: number | null;
        to?: number | null;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();

const linkClass =
    'inline-flex h-8 items-center gap-1 rounded-md border px-2.5 text-xs';
</script>

<template>
    <nav
        v-if="meta.last_page > 1"
        class="flex items-center justify-between gap-3 text-sm"
        aria-label="Pages"
    >
        <p class="font-mono text-xs text-muted-foreground">
            <template v-if="meta.from"
                >{{ formatNumber(meta.from) }}-{{
                    formatNumber(meta.to ?? 0)
                }}
                of </template
            >{{ formatNumber(meta.total) }}
        </p>
        <div class="flex gap-1">
            <Link
                v-if="meta.prev_page_url"
                :href="meta.prev_page_url"
                :class="[linkClass, 'hover:bg-accent']"
            >
                <ChevronLeft class="size-3.5" /> Previous
            </Link>
            <span
                v-else
                :class="[linkClass, 'opacity-40']"
                aria-disabled="true"
            >
                <ChevronLeft class="size-3.5" /> Previous
            </span>
            <Link
                v-if="meta.next_page_url"
                :href="meta.next_page_url"
                :class="[linkClass, 'hover:bg-accent']"
            >
                Next <ChevronRight class="size-3.5" />
            </Link>
            <span
                v-else
                :class="[linkClass, 'opacity-40']"
                aria-disabled="true"
            >
                Next <ChevronRight class="size-3.5" />
            </span>
        </div>
    </nav>
</template>
