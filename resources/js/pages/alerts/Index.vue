<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';

import EmptyState from '@/components/common/EmptyState.vue';
import NativeSelect from '@/components/common/NativeSelect.vue';
import PageHeader from '@/components/common/PageHeader.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime, timeAgo } from '@/lib/format';
import { index as channelsIndex } from '@/routes/channels';
import {
    destroy as destroyRule,
    store as storeRule,
    update as updateRule,
} from '@/routes/projects/alerts';
import type { ProjectRef } from '@/types/rustybar';

type Rule = {
    id: number;
    name: string;
    trigger: 'new_issue' | 'regression' | 'threshold';
    threshold_count: number | null;
    threshold_window_minutes: number | null;
    environment: string | null;
    min_level: string | null;
    cooldown_minutes: number;
    is_active: boolean;
    last_fired_at: string | null;
    channel_ids: number[];
};

type Channel = { id: number; name: string; type: string; is_active: boolean };

const props = defineProps<{
    project: ProjectRef;
    rules: Rule[];
    channels: Channel[];
    environments: string[];
    levels: string[];
    triggers: string[];
    can: { manage: boolean };
}>();

const triggerLabels: Record<string, string> = {
    new_issue: 'A new issue',
    regression: 'A resolved issue comes back',
    threshold: 'An issue gets many events',
};

const open = ref(false);
const editingId = ref<number | null>(null);
const deleting = ref<Rule | null>(null);

const form = useForm({
    name: '',
    trigger: 'new_issue',
    threshold_count: 100 as number | string,
    threshold_window_minutes: 60 as number | string,
    environment: '',
    min_level: '',
    cooldown_minutes: 60,
    is_active: true,
    channel_ids: [] as number[],
});

function openCreate(): void {
    form.reset();
    form.clearErrors();
    form.name = 'New issues';
    form.channel_ids = props.channels
        .filter((channel) => channel.is_active)
        .map((channel) => channel.id);
    editingId.value = null;
    open.value = true;
}

function openEdit(rule: Rule): void {
    form.clearErrors();
    form.name = rule.name;
    form.trigger = rule.trigger;
    form.threshold_count = rule.threshold_count ?? 100;
    form.threshold_window_minutes = rule.threshold_window_minutes ?? 60;
    form.environment = rule.environment ?? '';
    form.min_level = rule.min_level ?? '';
    form.cooldown_minutes = rule.cooldown_minutes;
    form.is_active = rule.is_active;
    form.channel_ids = [...rule.channel_ids];
    editingId.value = rule.id;
    open.value = true;
}

function save(): void {
    const route =
        editingId.value === null
            ? storeRule(props.project.id)
            : updateRule({
                  project: props.project.id,
                  alertRule: editingId.value,
              });

    form.submit(route, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}

function toggleChannel(id: number, value: boolean | 'indeterminate'): void {
    form.channel_ids =
        value === true
            ? [...form.channel_ids, id]
            : form.channel_ids.filter((item) => item !== id);
}

function setActive(rule: Rule, active: boolean): void {
    router.patch(
        updateRule({ project: props.project.id, alertRule: rule.id }).url,
        { is_active: active },
        { preserveScroll: true },
    );
}

function remove(): void {
    if (deleting.value) {
        router.delete(
            destroyRule({
                project: props.project.id,
                alertRule: deleting.value.id,
            }).url,
            {
                preserveScroll: true,
                onFinish: () => (deleting.value = null),
            },
        );
    }
}

function describe(rule: Rule): string {
    const parts = [
        rule.trigger === 'threshold'
            ? `${rule.threshold_count} events in ${rule.threshold_window_minutes} minutes`
            : triggerLabels[rule.trigger],
    ];

    parts.push(
        rule.environment ? `in ${rule.environment}` : 'in all environments',
    );

    if (rule.min_level) {
        parts.push(`level ${rule.min_level} or more severe`);
    }

    return parts.join(', ');
}

const channelNames = computed(
    () => new Map(props.channels.map((channel) => [channel.id, channel.name])),
);
const environmentOptions = computed(() => [
    { value: '', label: 'All environments' },
    ...props.environments.map((name) => ({ value: name, label: name })),
]);
const levelOptions = computed(() => [
    { value: '', label: 'All levels' },
    ...props.levels.map((level) => ({
        value: level,
        label: `${level} or more severe`,
    })),
]);
const triggerOptions = computed(() =>
    props.triggers.map((trigger) => ({
        value: trigger,
        label: triggerLabels[trigger] ?? trigger,
    })),
);
</script>

<template>
    <Head :title="`Alerts - ${project.name}`" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 px-4 py-6 sm:px-6">
        <PageHeader
            title="Alert rules"
            description="A rule sends a notification to its channels when it matches. A muted issue sends no alert."
        >
            <template #actions>
                <Button v-if="can.manage" size="sm" @click="openCreate"
                    ><Plus /> New rule</Button
                >
            </template>
        </PageHeader>

        <p
            v-if="!channels.length"
            class="rounded-lg border border-amber-600/30 bg-amber-500/10 px-4 py-3 text-sm"
        >
            The organization has no notification channel. A rule needs one.
            <Link
                :href="channelsIndex().url"
                class="font-medium underline underline-offset-2"
                >Add a channel</Link
            >.
        </p>

        <ul v-if="rules.length" class="flex flex-col gap-3">
            <li
                v-for="rule in rules"
                :key="rule.id"
                class="rounded-xl border bg-card p-4 shadow-sm"
            >
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                >
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-medium break-words">
                                {{ rule.name }}
                            </h2>
                            <span
                                :class="[
                                    'rounded-sm border px-1.5 text-[11px] font-medium',
                                    rule.is_active
                                        ? 'border-emerald-600/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'
                                        : 'bg-muted text-muted-foreground',
                                ]"
                                >{{
                                    rule.is_active ? 'Active' : 'Paused'
                                }}</span
                            >
                        </div>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ describe(rule) }}.
                        </p>
                        <p class="mt-2 flex flex-wrap gap-1.5 text-xs">
                            <span
                                v-for="id in rule.channel_ids"
                                :key="id"
                                class="rounded-sm border px-1.5 py-px"
                                >{{ channelNames.get(id) }}</span
                            >
                            <span
                                v-if="!rule.channel_ids.length"
                                class="text-amber-700 dark:text-amber-400"
                                >No channel. This rule sends nothing.</span
                            >
                        </p>
                        <p class="mt-2 font-mono text-xs text-muted-foreground">
                            <span :title="formatDateTime(rule.last_fired_at)"
                                >last alert
                                {{
                                    rule.last_fired_at
                                        ? timeAgo(rule.last_fired_at)
                                        : 'never'
                                }}</span
                            >
                            <template v-if="rule.trigger === 'threshold'">
                                / cooldown
                                {{ rule.cooldown_minutes }} min</template
                            >
                        </p>
                    </div>
                    <div v-if="can.manage" class="flex shrink-0 gap-1">
                        <Button
                            size="sm"
                            variant="ghost"
                            @click="openEdit(rule)"
                            >Edit</Button
                        >
                        <Button
                            size="sm"
                            variant="ghost"
                            @click="setActive(rule, !rule.is_active)"
                            >{{ rule.is_active ? 'Pause' : 'Resume' }}</Button
                        >
                        <Button
                            size="sm"
                            variant="ghost"
                            class="text-red-600 dark:text-red-400"
                            @click="deleting = rule"
                            >Delete</Button
                        >
                    </div>
                </div>
            </li>
        </ul>
        <EmptyState
            v-else
            title="No alert rules."
            description="Add a rule to get an email, a Slack or Discord message, or a webhook when a new issue starts or a resolved issue comes back."
        >
            <Button v-if="can.manage" size="sm" @click="openCreate"
                ><Plus /> New rule</Button
            >
        </EmptyState>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{
                        editingId === null
                            ? 'New alert rule'
                            : 'Edit the alert rule'
                    }}</DialogTitle>
                    <DialogDescription
                        >The rule applies to the issues of
                        {{ project.name }}.</DialogDescription
                    >
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <div class="grid gap-2">
                        <Label for="rule-name">Name</Label>
                        <Input
                            id="rule-name"
                            v-model="form.name"
                            required
                            maxlength="255"
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="rule-trigger">Send when</Label>
                        <NativeSelect
                            id="rule-trigger"
                            v-model="form.trigger"
                            :options="triggerOptions"
                        />
                        <InputError :message="form.errors.trigger" />
                    </div>
                    <div
                        v-if="form.trigger === 'threshold'"
                        class="grid grid-cols-2 gap-3"
                    >
                        <div class="grid gap-2">
                            <Label for="rule-count">Events</Label>
                            <Input
                                id="rule-count"
                                v-model.number="form.threshold_count"
                                type="number"
                                min="1"
                                required
                            />
                            <InputError
                                :message="form.errors.threshold_count"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="rule-window">In minutes</Label>
                            <Input
                                id="rule-window"
                                v-model.number="form.threshold_window_minutes"
                                type="number"
                                min="1"
                                max="10080"
                                required
                            />
                            <InputError
                                :message="form.errors.threshold_window_minutes"
                            />
                        </div>
                        <div class="col-span-2 grid gap-2">
                            <Label for="rule-cooldown"
                                >Cooldown (minutes)</Label
                            >
                            <Input
                                id="rule-cooldown"
                                v-model.number="form.cooldown_minutes"
                                type="number"
                                min="0"
                                max="10080"
                                required
                            />
                            <p class="text-xs text-muted-foreground">
                                The rule sends at most one alert in this time.
                            </p>
                            <InputError
                                :message="form.errors.cooldown_minutes"
                            />
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="rule-environment">Environment</Label>
                            <NativeSelect
                                id="rule-environment"
                                v-model="form.environment"
                                :options="environmentOptions"
                            />
                            <InputError :message="form.errors.environment" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="rule-level">Level</Label>
                            <NativeSelect
                                id="rule-level"
                                v-model="form.min_level"
                                :options="levelOptions"
                            />
                            <InputError :message="form.errors.min_level" />
                        </div>
                    </div>
                    <fieldset class="grid gap-2">
                        <legend class="mb-1 text-sm font-medium">
                            Channels
                        </legend>
                        <p
                            v-if="!channels.length"
                            class="text-sm text-muted-foreground"
                        >
                            No channels yet.
                        </p>
                        <label
                            v-for="channel in channels"
                            :key="channel.id"
                            class="flex items-center gap-2 text-sm"
                        >
                            <Checkbox
                                :model-value="
                                    form.channel_ids.includes(channel.id)
                                "
                                @update:model-value="
                                    (value) => toggleChannel(channel.id, value)
                                "
                            />
                            {{ channel.name }}
                            <span
                                class="font-mono text-xs text-muted-foreground"
                                >{{ channel.type }}</span
                            >
                            <span
                                v-if="!channel.is_active"
                                class="text-xs text-muted-foreground"
                                >(paused)</span
                            >
                        </label>
                        <InputError :message="form.errors.channel_ids" />
                    </fieldset>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing">{{
                            editingId === null ? 'Create the rule' : 'Save'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="deleting !== null"
            @update:open="(value) => !value && (deleting = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Delete {{ deleting?.name }}?</DialogTitle>
                    <DialogDescription
                        >The rule stops at once. The channels
                        stay.</DialogDescription
                    >
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="deleting = null"
                        >Cancel</Button
                    >
                    <Button variant="destructive" @click="remove"
                        >Delete the rule</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
