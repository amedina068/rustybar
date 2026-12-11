<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';

import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, timeAgo } from '@/lib/format';
import { store as storeComment } from '@/routes/projects/issues/comments';
import type { ActivityItem } from '@/types/rustybar';

const props = defineProps<{
    activity: ActivityItem[];
    projectId: number;
    issueId: number;
    canComment: boolean;
}>();

const form = useForm({ body: '' });

function submit(): void {
    form.submit(
        storeComment({ project: props.projectId, issue: props.issueId }),
        {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        },
    );
}

function describe(item: ActivityItem): string {
    const data = item.data ?? {};

    switch (item.type) {
        case 'resolved':
            return 'resolved the issue';
        case 'resolved_in_release':
            return `resolved the issue in ${String(data.release ?? 'a release')}`;
        case 'unresolved':
            return 'unresolved the issue';
        case 'muted':
            return data.until
                ? `muted the issue until ${formatDateTime(String(data.until))}`
                : 'muted the issue';
        case 'unmuted':
            return 'The mute ended';
        case 'assigned':
            return `assigned the issue to ${String(data.assignee_name ?? 'a member')}`;
        case 'unassigned':
            return 'removed the assignee';
        case 'regression':
            return 'The issue came back';
        default:
            return item.type.replaceAll('_', ' ');
    }
}
</script>

<template>
    <section
        class="min-w-0 rounded-xl border bg-card shadow-sm"
        aria-labelledby="activity-title"
    >
        <header class="border-b px-4 py-3">
            <h2 id="activity-title" class="text-sm font-medium">Activity</h2>
        </header>
        <form
            v-if="canComment"
            class="border-b px-4 py-3"
            @submit.prevent="submit"
        >
            <label for="comment-body" class="sr-only">Comment</label>
            <textarea
                id="comment-body"
                v-model="form.body"
                rows="2"
                maxlength="10000"
                placeholder="Add a comment"
                class="w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                @keydown.meta.enter="submit"
                @keydown.ctrl.enter="submit"
            />
            <InputError :message="form.errors.body" />
            <div class="mt-2 flex justify-end">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="form.processing || !form.body.trim()"
                    >Comment</Button
                >
            </div>
        </form>
        <p
            v-if="!activity.length"
            class="px-4 py-6 text-sm text-muted-foreground"
        >
            No activity yet.
        </p>
        <ol v-else class="divide-y">
            <li
                v-for="item in activity"
                :key="item.key"
                class="px-4 py-2.5 text-sm"
            >
                <template v-if="item.type === 'comment'">
                    <div class="flex items-baseline justify-between gap-2">
                        <span class="font-medium">{{
                            item.user ?? 'A removed user'
                        }}</span>
                        <time
                            class="font-mono text-xs text-muted-foreground"
                            :datetime="item.created_at"
                            :title="formatDateTime(item.created_at)"
                            >{{ timeAgo(item.created_at) }}</time
                        >
                    </div>
                    <p class="mt-1 break-words whitespace-pre-wrap">
                        {{ item.body }}
                    </p>
                </template>
                <div
                    v-else
                    class="flex items-baseline justify-between gap-2 text-muted-foreground"
                >
                    <span>
                        <span
                            v-if="item.user"
                            class="font-medium text-foreground"
                            >{{ item.user }}</span
                        >
                        {{ describe(item) }}
                    </span>
                    <time
                        class="shrink-0 font-mono text-xs"
                        :datetime="item.created_at"
                        :title="formatDateTime(item.created_at)"
                        >{{ timeAgo(item.created_at) }}</time
                    >
                </div>
            </li>
        </ol>
    </section>
</template>
