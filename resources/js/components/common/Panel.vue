<script setup lang="ts">
defineProps<{ title?: string; description?: string; flush?: boolean }>();
</script>

<template>
    <section class="min-w-0 rounded-xl border bg-card shadow-sm">
        <header
            v-if="title || $slots.actions"
            class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-3"
        >
            <div class="min-w-0">
                <h2 v-if="title" class="text-sm font-medium">{{ title }}</h2>
                <p v-if="description" class="text-xs text-muted-foreground">
                    {{ description }}
                </p>
            </div>
            <div
                v-if="$slots.actions"
                class="flex flex-wrap items-center gap-2"
            >
                <slot name="actions" />
            </div>
        </header>
        <div :class="flush ? '' : 'p-4'">
            <slot />
        </div>
    </section>
</template>
