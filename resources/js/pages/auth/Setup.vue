<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { watchEffect } from 'vue';

import CopyButton from '@/components/common/CopyButton.vue';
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

const props = defineProps<{
    token: string;
    tokenIsValid: boolean;
    tokenWasWrong: boolean;
    setupUrlCommands: SetupUrlCommand[];
    defaults: { organization: string; project: string };
}>();

watchEffect(() => {
    setLayoutProps(
        props.tokenIsValid
            ? {
                  title: 'Set up rustybar',
                  description:
                      'Create the owner account, the organization and the first project of this instance.',
              }
            : {
                  title: 'Find the setup URL',
                  description:
                      'This instance has no account yet. The setup URL holds a token that proves that you operate this server.',
              },
    );
});
</script>

<template>
    <Head title="Set up" />

    <div v-if="!tokenIsValid" class="flex flex-col gap-6">
        <p
            v-if="tokenWasWrong"
            class="rounded-lg border border-red-600/30 bg-red-500/10 px-3 py-2 text-sm font-medium text-red-700 dark:text-red-400"
            role="alert"
        >
            The token in this URL is not correct. Copy the full setup URL again.
        </p>

        <div class="flex flex-col gap-3">
            <p class="text-sm text-muted-foreground">
                On the server, run the command for your install. The last line
                of the output is the setup URL.
            </p>
            <dl class="flex flex-col gap-2">
                <div
                    v-for="item in setupUrlCommands"
                    :key="item.command"
                    class="flex items-center gap-2 rounded-lg border bg-muted/50 py-1 pr-1 pl-3 dark:bg-muted/30"
                >
                    <div class="min-w-0 flex-1">
                        <dt class="text-xs text-muted-foreground">
                            {{ item.label }}
                        </dt>
                        <dd class="truncate font-mono text-[13px]">
                            {{ item.command }}
                        </dd>
                    </div>
                    <CopyButton
                        :value="item.command"
                        :label="`Copy the ${item.label} command`"
                    />
                </div>
            </dl>
            <p class="text-xs text-muted-foreground">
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
                    placeholder="http://localhost:8080/setup?token=..."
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

        <fieldset class="grid gap-4">
            <legend
                class="mb-3 text-xs font-medium tracking-wide text-muted-foreground uppercase"
            >
                Owner account
            </legend>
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
        </fieldset>

        <fieldset class="grid gap-4">
            <legend
                class="mb-3 text-xs font-medium tracking-wide text-muted-foreground uppercase"
            >
                Workspace
            </legend>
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
                    aria-describedby="project-hint"
                />
                <p id="project-hint" class="text-xs text-muted-foreground">
                    A project receives the errors of one app. You can add more
                    projects later.
                </p>
                <InputError :message="errors.project" />
            </div>
        </fieldset>

        <div class="flex flex-col gap-3">
            <Button
                type="submit"
                class="w-full"
                :disabled="processing"
                data-test="setup-button"
            >
                <Spinner v-if="processing" />
                Create the owner account
            </Button>
            <p class="text-center text-xs text-muted-foreground">
                Next, rustybar shows the DSN of the project and the SDK
                snippets.
            </p>
        </div>
    </Form>
</template>
