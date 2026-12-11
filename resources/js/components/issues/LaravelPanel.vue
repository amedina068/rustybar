<script setup lang="ts">
import { computed } from 'vue';

import type { LaravelInfo } from '@/types/rustybar';

const props = defineProps<{ laravel: LaravelInfo }>();

const title = computed(() => {
    switch (props.laravel.kind) {
        case 'queue_job':
            return 'Queue job';
        case 'command':
            return 'Artisan command';
        case 'route':
            return 'HTTP route';
        default:
            return 'Laravel';
    }
});

const rows = computed<[string, string][]>(() => {
    const laravel = props.laravel;
    const result: [string, string][] = [];
    const add = (label: string, value: unknown) => {
        if (value !== null && value !== undefined && value !== '') {
            result.push([
                label,
                typeof value === 'object'
                    ? JSON.stringify(value)
                    : String(value),
            ]);
        }
    };

    if (laravel.queue_job) {
        add('Job', laravel.queue_job.job);
        add('Queue', laravel.queue_job.queue);
        add('Connection', laravel.queue_job.connection);
        add('Attempt', laravel.queue_job.attempts);
        add('Message id', laravel.queue_job.message_id);
    }

    if (laravel.command) {
        add('Command', laravel.command.name);
        add('Input', laravel.command.input);
        add('Exit code', laravel.command.exit_code);
        add('Scheduled', laravel.command.scheduled ? 'yes' : null);
    }

    if (laravel.route) {
        add('Method', laravel.route.method);
        add('Route', laravel.route.uri);
        add('Name', laravel.route.name);
        add('Action', laravel.route.action);
        add('URL', laravel.route.url);
    }

    return result;
});

const versions = computed(() =>
    [
        props.laravel.versions.laravel
            ? `Laravel ${props.laravel.versions.laravel}`
            : null,
        props.laravel.versions.php ? `PHP ${props.laravel.versions.php}` : null,
        props.laravel.versions.sdk,
    ].filter((item): item is string => !!item),
);
</script>

<template>
    <section
        class="min-w-0 overflow-hidden rounded-xl border border-red-500/25 bg-card shadow-sm"
        aria-labelledby="laravel-title"
    >
        <header
            class="flex flex-wrap items-center justify-between gap-2 border-b bg-red-500/5 px-4 py-3"
        >
            <h2
                id="laravel-title"
                class="flex items-center gap-2 text-sm font-medium"
            >
                <svg
                    viewBox="0 0 24 24"
                    class="size-4 text-red-600 dark:text-red-400"
                    fill="currentColor"
                    aria-hidden="true"
                >
                    <path
                        d="M3 5.5 8 2.6l5 2.9v5.2l4-2.3 4 2.3v5.8l-9 5.2-9-5.2zm2 1.2v9.5l7 4 7-4v-3.4l-7 4-5-2.9V8.2zm3-1.7L5.9 6.2 8 7.4l2.1-1.2zm9 4.6-2.1 1.2 2.1 1.2 2.1-1.2zm-7-1.9-2 1.2v4.6l2-1.2zm4 4.6v2.4l4-2.3v-2.4z"
                    />
                </svg>
                Laravel: {{ title }}
            </h2>
            <span class="font-mono text-[11px] text-muted-foreground">{{
                versions.join(' / ')
            }}</span>
        </header>
        <dl v-if="rows.length" class="divide-y px-4 text-[13px]">
            <div
                v-for="[label, value] in rows"
                :key="label"
                class="grid gap-x-4 py-1.5 sm:grid-cols-[8rem_1fr]"
            >
                <dt class="text-muted-foreground">{{ label }}</dt>
                <dd class="min-w-0 font-mono break-all">{{ value }}</dd>
            </div>
        </dl>
        <p v-else class="px-4 py-3 text-sm text-muted-foreground">
            The SDK sent no route, job or command for this event.
        </p>
    </section>
</template>
