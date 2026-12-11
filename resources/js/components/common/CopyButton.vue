<script setup lang="ts">
import { Check, Copy } from '@lucide/vue';
import { ref } from 'vue';

const props = withDefaults(defineProps<{ value: string; label?: string }>(), {
    label: 'Copy',
});

const copied = ref(false);

function copyWithTextField(value: string): void {
    // Plain HTTP has no clipboard API. A hidden text field works there.
    const field = document.createElement('textarea');
    field.value = value;
    field.setAttribute('readonly', '');
    field.style.position = 'fixed';
    field.style.opacity = '0';
    document.body.appendChild(field);
    field.select();
    document.execCommand('copy');
    document.body.removeChild(field);
}

async function copy(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.value);
    } catch {
        copyWithTextField(props.value);
    }

    copied.value = true;
    setTimeout(() => (copied.value = false), 1500);
}
</script>

<template>
    <button
        type="button"
        class="inline-flex size-7 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
        :aria-label="copied ? 'Copied' : label"
        :title="copied ? 'Copied' : label"
        @click="copy"
    >
        <Check v-if="copied" class="size-4 text-emerald-600" />
        <Copy v-else class="size-4" />
    </button>
</template>
