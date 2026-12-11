<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';

import EmptyState from '@/components/common/EmptyState.vue';
import PageHeader from '@/components/common/PageHeader.vue';
import Sparkline from '@/components/issues/Sparkline.vue';
import { Button } from '@/components/ui/button';
import { formatCount, formatDateTime, timeAgo } from '@/lib/format';
import { create as projectsCreate } from '@/routes/projects';
import { index as issuesIndex } from '@/routes/projects/issues';

type ProjectCard = {
    id: number;
    name: string;
    slug: string;
    platform: string | null;
    unresolved_count: number;
    events_24h: number;
    sparkline: number[];
    last_seen: string | null;
};

defineProps<{ projects: ProjectCard[]; can: { create: boolean } }>();
</script>

<template>
    <Head title="Projects" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-6 sm:px-6">
        <PageHeader
            title="Projects"
            description="Each project has its own DSN, Rollbar tokens, issues and alert rules."
        >
            <template #actions>
                <Button v-if="can.create" as-child size="sm">
                    <Link :href="projectsCreate().url"
                        ><Plus /> New project</Link
                    >
                </Button>
            </template>
        </PageHeader>

        <ul
            v-if="projects.length"
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
        >
            <li v-for="project in projects" :key="project.id">
                <Link
                    :href="issuesIndex(project.id).url"
                    class="group flex h-full flex-col gap-4 rounded-xl border bg-card p-4 shadow-sm transition-colors hover:border-foreground/25 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h2
                                class="font-medium break-words group-hover:underline"
                            >
                                {{ project.name }}
                            </h2>
                            <p class="font-mono text-xs text-muted-foreground">
                                {{ project.platform ?? 'no platform' }} / id
                                {{ project.id }}
                            </p>
                        </div>
                        <span
                            :class="[
                                'shrink-0 rounded-sm border px-1.5 py-px font-mono text-xs',
                                project.unresolved_count > 0
                                    ? 'border-red-600/30 bg-red-500/10 text-red-600 dark:text-red-400'
                                    : 'text-muted-foreground',
                            ]"
                            :title="`${project.unresolved_count} unresolved issues`"
                        >
                            {{ formatCount(project.unresolved_count) }} open
                        </span>
                    </div>
                    <Sparkline
                        :values="project.sparkline"
                        :width="260"
                        :height="36"
                        class="w-full"
                        label="Events of the project in the last 24 hours"
                    />
                    <dl
                        class="mt-auto flex justify-between gap-2 font-mono text-xs text-muted-foreground"
                    >
                        <div>
                            <dt class="sr-only">Events in 24 hours</dt>
                            <dd>
                                {{ formatCount(project.events_24h) }} events in
                                24h
                            </dd>
                        </div>
                        <div>
                            <dt class="sr-only">Last event</dt>
                            <dd :title="formatDateTime(project.last_seen)">
                                {{
                                    project.last_seen
                                        ? timeAgo(project.last_seen)
                                        : 'no events'
                                }}
                            </dd>
                        </div>
                    </dl>
                </Link>
            </li>
        </ul>

        <EmptyState
            v-else
            title="No projects yet."
            :description="
                can.create
                    ? 'Create a project to get a DSN and a Rollbar token.'
                    : 'Ask an admin of the organization to create a project.'
            "
        >
            <Button v-if="can.create" as-child size="sm">
                <Link :href="projectsCreate().url"><Plus /> New project</Link>
            </Button>
        </EmptyState>
    </div>
</template>
