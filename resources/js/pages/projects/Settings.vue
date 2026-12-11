<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Eye, EyeOff, X } from '@lucide/vue';
import { ref } from 'vue';

import NativeSelect from '@/components/common/NativeSelect.vue';
import PageHeader from '@/components/common/PageHeader.vue';
import Panel from '@/components/common/Panel.vue';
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
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy as destroyProject } from '@/routes/projects';
import { update as updateEnvironment } from '@/routes/projects/environments';
import { update as updateSettings } from '@/routes/projects/settings';

type Settings = {
    id: number;
    name: string;
    slug: string;
    platform: string | null;
    event_retention_days: number;
    rate_limit_per_minute: number | null;
    scrub_defaults: boolean;
    scrub_rules: string[];
    grouping_version: number;
};

const props = defineProps<{
    project: Settings;
    platforms: { value: string; label: string }[];
    environments: { id: number; name: string; is_hidden: boolean }[];
    can: { update: boolean; delete: boolean };
}>();

const form = useForm({
    name: props.project.name,
    platform: props.project.platform ?? 'other',
    event_retention_days: props.project.event_retention_days,
    rate_limit_per_minute: (props.project.rate_limit_per_minute ?? '') as
        number | string,
    scrub_defaults: props.project.scrub_defaults,
    scrub_rules: [...props.project.scrub_rules],
});

const newRule = ref('');
const confirmName = ref('');
const deleteError = ref('');

function addRule(): void {
    const value = newRule.value.trim().toLowerCase();

    if (value && !form.scrub_rules.includes(value)) {
        form.scrub_rules.push(value);
    }

    newRule.value = '';
}

function removeRule(rule: string): void {
    form.scrub_rules = form.scrub_rules.filter((item) => item !== rule);
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        rate_limit_per_minute:
            String(data.rate_limit_per_minute) === ''
                ? null
                : Number(data.rate_limit_per_minute),
    })).submit(updateSettings(props.project.id), { preserveScroll: true });
}

function toggleEnvironment(environment: {
    id: number;
    is_hidden: boolean;
}): void {
    router.patch(
        updateEnvironment({
            project: props.project.id,
            environment: environment.id,
        }).url,
        { is_hidden: !environment.is_hidden },
        { preserveScroll: true },
    );
}

function deleteProject(): void {
    router.delete(destroyProject(props.project.id).url, {
        data: { confirm_name: confirmName.value },
        onError: (errors) =>
            (deleteError.value =
                errors.confirm_name ?? 'The project was not deleted.'),
    });
}
</script>

<template>
    <Head :title="`Settings - ${project.name}`" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 py-6 sm:px-6">
        <PageHeader
            title="Project settings"
            :description="`Project id ${project.id}. The id is the last part of the DSN.`"
        />

        <form class="flex flex-col gap-6" @submit.prevent="submit">
            <Panel title="General">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="name">Name</Label>
                        <Input
                            id="name"
                            v-model="form.name"
                            required
                            maxlength="255"
                            :disabled="!can.update"
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="platform">Platform</Label>
                        <NativeSelect
                            id="platform"
                            v-model="form.platform"
                            :options="platforms"
                            :disabled="!can.update"
                        />
                        <InputError :message="form.errors.platform" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="retention">Event retention (days)</Label>
                        <Input
                            id="retention"
                            v-model.number="form.event_retention_days"
                            type="number"
                            min="1"
                            max="3650"
                            required
                            :disabled="!can.update"
                        />
                        <p class="text-xs text-muted-foreground">
                            Older events are deleted each night. The issues and
                            the counts stay.
                        </p>
                        <InputError
                            :message="form.errors.event_retention_days"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="rate-limit"
                            >Rate limit (events each minute)</Label
                        >
                        <Input
                            id="rate-limit"
                            v-model="form.rate_limit_per_minute"
                            type="number"
                            min="1"
                            placeholder="No limit"
                            :disabled="!can.update"
                        />
                        <p class="text-xs text-muted-foreground">
                            Over the limit, the SDK gets 429 with Retry-After.
                        </p>
                        <InputError
                            :message="form.errors.rate_limit_per_minute"
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <span class="text-sm font-medium"
                            >Grouping version</span
                        >
                        <p class="text-sm text-muted-foreground">
                            <span class="font-mono text-foreground"
                                >v{{ project.grouping_version }}</span
                            >. New issues use this version. It does not split
                            the existing issues.
                        </p>
                    </div>
                </div>
            </Panel>

            <Panel
                title="Personal data (PII)"
                description="The ingest removes these values before it stores an event."
            >
                <div class="flex flex-col gap-4">
                    <label class="flex items-start gap-3">
                        <Checkbox
                            v-model="form.scrub_defaults"
                            class="mt-0.5"
                            :disabled="!can.update"
                        />
                        <span class="text-sm">
                            <span class="font-medium"
                                >Use the default rules</span
                            >
                            <span class="block text-muted-foreground">
                                Filter passwords, tokens, secrets, cookies, the
                                Authorization header and card numbers.
                            </span>
                        </span>
                    </label>
                    <div class="grid gap-2">
                        <Label for="new-rule">Extra key words</Label>
                        <p class="text-xs text-muted-foreground">
                            A key that contains one of these words gets the
                            value <code class="font-mono">[Filtered]</code>, for
                            example <code class="font-mono">iban</code> or
                            <code class="font-mono">phone</code>.
                        </p>
                        <ul
                            v-if="form.scrub_rules.length"
                            class="flex flex-wrap gap-1.5"
                        >
                            <li
                                v-for="rule in form.scrub_rules"
                                :key="rule"
                                class="inline-flex items-center gap-1 rounded-sm border bg-muted/50 py-0.5 pr-0.5 pl-2 font-mono text-xs"
                            >
                                {{ rule }}
                                <button
                                    v-if="can.update"
                                    type="button"
                                    class="rounded-sm p-0.5 text-muted-foreground hover:bg-accent hover:text-foreground"
                                    :aria-label="`Remove ${rule}`"
                                    @click="removeRule(rule)"
                                >
                                    <X class="size-3" />
                                </button>
                            </li>
                        </ul>
                        <div v-if="can.update" class="flex gap-2">
                            <Input
                                id="new-rule"
                                v-model="newRule"
                                maxlength="64"
                                placeholder="iban"
                                class="font-mono"
                                @keydown.enter.prevent="addRule"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="!newRule.trim()"
                                @click="addRule"
                                >Add</Button
                            >
                        </div>
                        <InputError
                            :message="
                                form.errors.scrub_rules ??
                                Object.entries(form.errors).find(([key]) =>
                                    key.startsWith('scrub_rules.'),
                                )?.[1]
                            "
                        />
                    </div>
                </div>
            </Panel>

            <div v-if="can.update" class="flex justify-end">
                <Button
                    type="submit"
                    :disabled="form.processing || !form.isDirty"
                    >Save the settings</Button
                >
            </div>
            <p v-else class="text-sm text-muted-foreground">
                Only an admin or an owner can change these settings.
            </p>
        </form>

        <Panel
            title="Environments"
            description="A hidden environment is not in the filters. Its events stay."
        >
            <p
                v-if="!environments.length"
                class="text-sm text-muted-foreground"
            >
                No environments yet. They come from the environment option of
                the SDK.
            </p>
            <ul v-else class="divide-y">
                <li
                    v-for="environment in environments"
                    :key="environment.id"
                    class="flex items-center justify-between gap-3 py-2"
                >
                    <span
                        :class="[
                            'font-mono text-sm',
                            environment.is_hidden
                                ? 'text-muted-foreground line-through'
                                : '',
                        ]"
                        >{{ environment.name }}</span
                    >
                    <Button
                        v-if="can.update"
                        size="sm"
                        variant="ghost"
                        @click="toggleEnvironment(environment)"
                    >
                        <component :is="environment.is_hidden ? Eye : EyeOff" />
                        {{ environment.is_hidden ? 'Show' : 'Hide' }}
                    </Button>
                </li>
            </ul>
        </Panel>

        <section
            v-if="can.delete"
            class="rounded-xl border border-red-600/30 p-4"
        >
            <h2 class="text-sm font-medium text-red-600 dark:text-red-400">
                Delete the project
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                This deletes the keys, the issues, the events and the alert
                rules of the project. The SDKs get 403 at once.
            </p>
            <Dialog>
                <DialogTrigger as-child>
                    <Button variant="destructive" size="sm" class="mt-3"
                        >Delete the project</Button
                    >
                </DialogTrigger>
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Delete {{ project.name }}?</DialogTitle>
                        <DialogDescription
                            >You cannot undo this. Type the project name to
                            confirm.</DialogDescription
                        >
                    </DialogHeader>
                    <form class="grid gap-2" @submit.prevent="deleteProject">
                        <Label for="confirm-name">Project name</Label>
                        <Input
                            id="confirm-name"
                            v-model="confirmName"
                            autocomplete="off"
                        />
                        <InputError :message="deleteError" />
                        <DialogFooter class="mt-2">
                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="confirmName !== project.name"
                                >Delete</Button
                            >
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </section>
    </div>
</template>
