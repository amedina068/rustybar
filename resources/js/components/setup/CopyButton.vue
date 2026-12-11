<script setup lang="ts">
import { Check, Copy } from '@lucide/vue';
import { onBeforeUnmount, ref } from 'vue';

import { cn } from '@/lib/utils';

const props = defineProps<{
    value: string;
    label?: string;
    class?: string;
}>();

const copied = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

function copyWithTextarea(value: string): void {
    // The Clipboard API needs HTTPS or localhost. On plain HTTP, select the
    // text in a temporary field and use the old copy command.
    const field = document.createElement('textarea');
    field.value = value;
    field.setAttribute('readonly', '');
    field.style.position = 'fixed';
    field.style.opacity = '0';
    document.body.appendChild(field);
    field.select();
    document.execCommand('copy');
    field.remove();
}

async function copy(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.value);
    } catch {
        copyWithTextarea(props.value);
    }

    copied.value = true;
    clearTimeout(timer);
    timer = setTimeout(() => (copied.value = false), 1500);
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <button
        type="button"
        :class="
            cn(
                'inline-flex size-8 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                props.class,
            )
        "
        :aria-label="copied ? 'Copied' : (label ?? 'Copy')"
        :title="copied ? 'Copied' : (label ?? 'Copy')"
        data-test="copy-button"
        @click="copy"
    >
        <Check v-if="copied" class="size-4 text-emerald-600" />
        <Copy v-else class="size-4" />
    </button>
</template>
