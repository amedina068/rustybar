<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Mail, MessageSquare, Plus, Send, Webhook } from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { ref } from 'vue';

import CopyField from '@/components/common/CopyField.vue';
import EmptyState from '@/components/common/EmptyState.vue';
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
import {
    destroy as destroyChannel,
    store as storeChannel,
    test as testChannel,
    update as updateChannel,
} from '@/routes/channels';

type Channel = {
    id: number;
    type: 'email' | 'slack' | 'discord' | 'webhook';
    name: string;
    is_active: boolean;
    target: string;
    secret: string | null;
    config: { address?: string; url?: string } | null;
    last_error: string | null;
    last_error_at: string | null;
    rules_count: number;
};

defineProps<{
    channels: Channel[];
    types: string[];
    can: { manage: boolean };
}>();

const typeInfo: Record<
    string,
    { label: string; icon: LucideIcon; hint: string }
> = {
    email: {
        label: 'Email',
        icon: Mail,
        hint: 'Sends with the mail settings of this instance (MAIL_MAILER).',
    },
    slack: {
        label: 'Slack',
        icon: MessageSquare,
        hint: 'Make an incoming webhook in Slack. The URL starts with https://hooks.slack.com/.',
    },
    discord: {
        label: 'Discord',
        icon: MessageSquare,
        hint: 'In Discord, open the channel settings, Integrations, Webhooks.',
    },
    webhook: {
        label: 'Webhook',
        icon: Webhook,
        hint: 'A signed JSON POST to your URL. Check X-Rustybar-Signature with the secret.',
    },
};

const open = ref(false);
const editing = ref<Channel | null>(null);
const deleting = ref<Channel | null>(null);
const testing = ref<number | null>(null);

const form = useForm({
    type: 'email',
    name: '',
    address: '',
    url: '',
    is_active: true,
    rotate_secret: false,
});

function openCreate(type: string): void {
    form.reset();
    form.clearErrors();
    form.type = type;
    form.name = typeInfo[type]?.label ?? type;
    editing.value = null;
    open.value = true;
}

function openEdit(channel: Channel): void {
    form.clearErrors();
    form.type = channel.type;
    form.name = channel.name;
    form.address = channel.config?.address ?? '';
    form.url = channel.config?.url ?? '';
    form.is_active = channel.is_active;
    form.rotate_secret = false;
    editing.value = channel;
    open.value = true;
}

function save(): void {
    if (editing.value) {
        form.transform((data) => ({
            name: data.name,
            address: data.address,
            url: data.url,
            is_active: data.is_active,
            rotate_secret: data.rotate_secret,
        })).submit(updateChannel(editing.value.id), {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
        });

        return;
    }

    form.transform((data) => data).submit(storeChannel(), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}

function sendTest(channel: Channel): void {
    router.post(
        testChannel(channel.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (testing.value = channel.id),
            onFinish: () => (testing.value = null),
        },
    );
}

function remove(): void {
    if (deleting.value) {
        router.delete(destroyChannel(deleting.value.id).url, {
            preserveScroll: true,
            onFinish: () => (deleting.value = null),
        });
    }
}
</script>

<template>
    <Head title="Notification channels" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 px-4 py-6 sm:px-6">
        <PageHeader
            title="Notification channels"
            description="The places where alerts go. The alert rules of each project choose their channels."
        >
            <template #actions>
                <template v-if="can.manage">
                    <Button
                        v-for="type in types"
                        :key="type"
                        size="sm"
                        variant="outline"
                        @click="openCreate(type)"
                    >
                        <Plus /> {{ typeInfo[type]?.label ?? type }}
                    </Button>
                </template>
            </template>
        </PageHeader>

        <ul v-if="channels.length" class="flex flex-col gap-3">
            <li
                v-for="channel in channels"
                :key="channel.id"
                class="rounded-xl border bg-card p-4 shadow-sm"
            >
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                >
                    <div class="flex min-w-0 gap-3">
                        <span
                            class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-md border bg-muted/40"
                        >
                            <component
                                :is="typeInfo[channel.type]?.icon ?? Webhook"
                                class="size-4"
                            />
                        </span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-medium break-words">
                                    {{ channel.name }}
                                </h2>
                                <span
                                    class="rounded-sm border px-1.5 font-mono text-[11px]"
                                    >{{ channel.type }}</span
                                >
                                <span
                                    v-if="!channel.is_active"
                                    class="rounded-sm bg-muted px-1.5 text-[11px] text-muted-foreground"
                                    >Paused</span
                                >
                            </div>
                            <p
                                class="mt-0.5 font-mono text-xs break-all text-muted-foreground"
                            >
                                {{ channel.target }}
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{
                                    channel.rules_count === 1
                                        ? '1 rule sends here.'
                                        : `${channel.rules_count} rules send here.`
                                }}
                            </p>
                        </div>
                    </div>
                    <div
                        v-if="can.manage"
                        class="flex shrink-0 flex-wrap gap-1"
                    >
                        <Button
                            size="sm"
                            variant="outline"
                            :disabled="testing === channel.id"
                            @click="sendTest(channel)"
                        >
                            <Send />
                            {{
                                testing === channel.id
                                    ? 'Sending'
                                    : 'Send a test'
                            }}
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            @click="openEdit(channel)"
                            >Edit</Button
                        >
                        <Button
                            size="sm"
                            variant="ghost"
                            class="text-red-600 dark:text-red-400"
                            @click="deleting = channel"
                            >Delete</Button
                        >
                    </div>
                </div>
                <div v-if="channel.secret" class="mt-3 grid gap-1 sm:max-w-xl">
                    <span class="text-xs text-muted-foreground"
                        >Signing secret</span
                    >
                    <CopyField
                        :value="channel.secret"
                        label="the signing secret"
                    />
                </div>
                <p
                    v-if="channel.last_error"
                    class="mt-3 rounded-md border border-red-600/30 bg-red-500/10 px-3 py-2 text-xs break-words text-red-700 dark:text-red-400"
                    role="status"
                >
                    The last send failed
                    <span :title="formatDateTime(channel.last_error_at)">{{
                        timeAgo(channel.last_error_at)
                    }}</span>:
                    <span class="font-mono">{{ channel.last_error }}</span>
                </p>
            </li>
        </ul>
        <EmptyState
            v-else
            title="No notification channels."
            :description="
                can.manage
                    ? 'Add an email address, a Slack or Discord webhook, or your own webhook.'
                    : 'Ask an admin to add a channel.'
            "
        />

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{
                        editing
                            ? `Edit ${editing.name}`
                            : `New ${typeInfo[form.type]?.label ?? form.type} channel`
                    }}</DialogTitle>
                    <DialogDescription>{{
                        typeInfo[form.type]?.hint
                    }}</DialogDescription>
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <div class="grid gap-2">
                        <Label for="channel-name">Name</Label>
                        <Input
                            id="channel-name"
                            v-model="form.name"
                            required
                            maxlength="255"
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div v-if="form.type === 'email'" class="grid gap-2">
                        <Label for="channel-address">Email address</Label>
                        <Input
                            id="channel-address"
                            v-model="form.address"
                            type="email"
                            required
                            placeholder="alerts@example.com"
                        />
                        <InputError :message="form.errors.address" />
                    </div>
                    <div v-else class="grid gap-2">
                        <Label for="channel-url">Webhook URL</Label>
                        <Input
                            id="channel-url"
                            v-model="form.url"
                            type="url"
                            required
                            class="font-mono"
                        />
                        <InputError :message="form.errors.url" />
                    </div>
                    <template v-if="editing">
                        <label class="flex items-center gap-2 text-sm">
                            <Checkbox v-model="form.is_active" /> Send alerts to
                            this channel
                        </label>
                        <label
                            v-if="form.type === 'webhook'"
                            class="flex items-center gap-2 text-sm"
                        >
                            <Checkbox v-model="form.rotate_secret" /> Make a new
                            signing secret
                        </label>
                    </template>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing">{{
                            editing ? 'Save' : 'Add the channel'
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
                        >The alert rules stop to send here. The rules
                        stay.</DialogDescription
                    >
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="deleting = null"
                        >Cancel</Button
                    >
                    <Button variant="destructive" @click="remove"
                        >Delete the channel</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
