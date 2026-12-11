<script setup lang="ts">
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <header
        class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
    >
        <div class="min-w-0">
            <h1 class="text-xl font-semibold tracking-tight">{{ title }}</h1>
            <p
                v-if="description"
                class="mt-0.5 max-w-prose text-sm text-muted-foreground"
            >
                {{ description }}
            </p>
        </div>
        <div
            v-if="$slots.actions"
            class="flex shrink-0 flex-wrap items-center gap-2"
        >
            <slot name="actions" />
        </div>
    </header>
</template>
