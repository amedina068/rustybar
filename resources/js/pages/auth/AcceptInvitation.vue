<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';

import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { login, logout } from '@/routes';
import { accept } from '@/routes/invitations';

defineOptions({
    layout: {
        title: 'Join an organization',
        description: 'rustybar has no public sign-up. An admin sends the link.',
    },
});

const props = defineProps<{
    invitation: {
        email: string;
        role: string;
        organization: string;
        expires_at: string;
    } | null;
    token: string;
    mode?: 'new' | 'login' | 'join' | 'other';
}>();

const form = useForm({
    name: '',
    password: '',
    password_confirmation: '',
    token: '',
});

function submit(): void {
    form.submit(accept(props.token), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head title="Join an organization" />

    <div v-if="!invitation" class="grid gap-4 text-center">
        <p class="text-sm">
            This invitation link does not work. It expired, or somebody used it.
        </p>
        <p class="text-sm text-muted-foreground">
            Ask an admin of the organization for a new link.
        </p>
    </div>

    <div v-else class="grid gap-6">
        <p class="text-center text-sm">
            Join
            <span class="font-medium">{{ invitation.organization }}</span> as
            <span class="font-mono">{{ invitation.role }}</span> with
            <span class="font-medium break-all">{{ invitation.email }}</span>.
        </p>

        <form v-if="mode === 'new'" class="grid gap-4" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="name">Your name</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    required
                    autocomplete="name"
                    v-focus
                />
                <InputError :message="form.errors.name" />
            </div>
            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    v-model="form.password"
                    required
                    autocomplete="new-password"
                />
                <InputError :message="form.errors.password" />
            </div>
            <div class="grid gap-2">
                <Label for="password_confirmation">Password again</Label>
                <PasswordInput
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    required
                    autocomplete="new-password"
                />
            </div>
            <InputError :message="form.errors.token" />
            <Button type="submit" class="w-full" :disabled="form.processing"
                >Make the account and join</Button
            >
        </form>

        <div v-else-if="mode === 'join'" class="grid gap-2">
            <Button class="w-full" :disabled="form.processing" @click="submit"
                >Join {{ invitation.organization }}</Button
            >
            <InputError :message="form.errors.token" />
        </div>

        <div
            v-else-if="mode === 'login'"
            class="grid gap-2 text-center text-sm"
        >
            <p>
                An account with this email exists. Log in, then open the link
                again.
            </p>
            <Button as-child class="w-full"
                ><Link :href="login().url">Log in</Link></Button
            >
        </div>

        <div v-else class="grid gap-2 text-center text-sm">
            <p>
                You are logged in with another email address. Log out, then open
                the link again.
            </p>
            <Button as-child variant="outline" class="w-full"
                ><Link :href="logout().url" method="post" as="button"
                    >Log out</Link
                ></Button
            >
        </div>
    </div>
</template>
