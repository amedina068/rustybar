<script setup lang="ts">
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <div class="rounded-xl border border-dashed px-6 py-10 text-center">
        <p class="text-sm font-medium">{{ title }}</p>
        <p
            v-if="description"
            class="mx-auto mt-1 max-w-md text-sm text-muted-foreground"
        >
            {{ description }}
        </p>
        <div v-if="$slots.default" class="mt-4 flex justify-center">
            <slot />
        </div>
    </div>
</template>
