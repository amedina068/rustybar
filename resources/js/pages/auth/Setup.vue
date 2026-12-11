<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';

import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

interface SetupUrlCommand {
    label: string;
    command: string;
}

defineOptions({
    layout: {
        title: 'Set up rustybar',
        description:
            'Create the owner account, the organization and the first project of this instance.',
    },
});

defineProps<{
    token: string;
    tokenIsValid: boolean;
    tokenWasWrong: boolean;
    setupUrlCommands: SetupUrlCommand[];
    defaults: { organization: string; project: string };
}>();
</script>

<template>
    <Head title="Set up" />

    <div v-if="!tokenIsValid" class="flex flex-col gap-6">
        <p
            v-if="tokenWasWrong"
            class="text-sm font-medium text-red-600 dark:text-red-500"
            role="alert"
        >
            The token in this URL is not correct.
        </p>

        <div
            class="rounded-md border bg-muted/40 p-4 text-sm text-muted-foreground"
        >
            <p>
                To create the owner account, open the setup URL. The URL holds a
                token that proves that you operate this server. On the server,
                run the command for your install. The output shows the setup
                URL.
            </p>
            <dl class="mt-3 space-y-3">
                <div v-for="item in setupUrlCommands" :key="item.command">
                    <dt class="text-xs">{{ item.label }}</dt>
                    <dd>
                        <code class="font-mono text-foreground">{{
                            item.command
                        }}</code>
                    </dd>
                </div>
            </dl>
            <p class="mt-3 text-xs">
                If your container has another name, use that name. In a
                container, put
                <code class="font-mono">docker exec &lt;container&gt;</code>
                before the artisan command.
            </p>
        </div>

        <Form action="/setup" method="get" class="flex flex-col gap-4">
            <div class="grid gap-2">
                <Label for="token">Setup token or setup URL</Label>
                <Input
                    id="token"
                    type="text"
                    name="token"
                    required
                    v-focus
                    autocomplete="off"
                    spellcheck="false"
                    class="font-mono"
                />
            </div>
            <Button type="submit" class="w-full" data-test="token-button">
                Continue
            </Button>
        </Form>
    </div>

    <Form
        v-else
        action="/setup"
        method="post"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <input type="hidden" name="token" :value="token" />
        <InputError :message="errors.token" />

        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    type="text"
                    name="name"
                    required
                    v-focus
                    autocomplete="name"
                    placeholder="Full name"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autocomplete="email"
                    placeholder="email@example.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="new-password"
                    placeholder="Password"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirm password</Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    placeholder="Confirm password"
                />
            </div>

            <div class="grid gap-2">
                <Label for="organization">Organization</Label>
                <Input
                    id="organization"
                    type="text"
                    name="organization"
                    :default-value="defaults.organization"
                    required
                />
                <InputError :message="errors.organization" />
            </div>

            <div class="grid gap-2">
                <Label for="project">First project</Label>
                <Input
                    id="project"
                    type="text"
                    name="project"
                    :default-value="defaults.project"
                    required
                />
                <InputError :message="errors.project" />
            </div>

            <Button
                type="submit"
                class="mt-2 w-full"
                :disabled="processing"
                data-test="setup-button"
            >
                <Spinner v-if="processing" />
                Create the owner account
            </Button>
        </div>
    </Form>
</template>
