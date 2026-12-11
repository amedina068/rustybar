<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

import PageHeader from '@/components/common/PageHeader.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/projects';

const props = defineProps<{ platforms: { value: string; label: string }[] }>();

const form = useForm({
    name: '',
    platform: props.platforms[0]?.value ?? 'other',
});

function submit(): void {
    form.submit(store());
}
</script>

<template>
    <Head title="New project" />

    <div class="mx-auto flex w-full max-w-2xl flex-col gap-6 px-4 py-6 sm:px-6">
        <PageHeader
            title="New project"
            description="A project receives the errors of one app. rustybar makes a Sentry DSN and a Rollbar token for it."
        />

        <form
            class="flex flex-col gap-6 rounded-xl border bg-card p-5 shadow-sm"
            @submit.prevent="submit"
        >
            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    required
                    maxlength="255"
                    placeholder="Checkout API"
                    autocomplete="off"
                    v-focus
                />
                <InputError :message="form.errors.name" />
            </div>

            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">Platform</legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <label
                        v-for="platform in platforms"
                        :key="platform.value"
                        :class="[
                            'flex cursor-pointer items-center justify-center rounded-md border px-3 py-2 text-center text-sm transition-colors has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50',
                            form.platform === platform.value
                                ? 'border-foreground bg-muted font-medium'
                                : 'hover:bg-muted/50',
                        ]"
                    >
                        <input
                            v-model="form.platform"
                            type="radio"
                            name="platform"
                            :value="platform.value"
                            class="sr-only"
                        />
                        {{ platform.label }}
                    </label>
                </div>
                <p class="text-xs text-muted-foreground">
                    The platform selects the setup snippets. You can change it
                    later.
                </p>
                <InputError :message="form.errors.platform" />
            </fieldset>

            <div class="flex justify-end">
                <Button type="submit" :disabled="form.processing"
                    >Create the project</Button
                >
            </div>
        </form>
    </div>
</template>
