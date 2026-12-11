<script setup lang="ts">
import {
    TabsContent,
    TabsIndicator,
    TabsList,
    TabsRoot,
    TabsTrigger,
} from 'reka-ui';
import { ref } from 'vue';

import CodeBlock from '@/components/setup/CodeBlock.vue';
import type { SdkGroup } from '@/types/sdk-snippets';

const props = defineProps<{
    groups: SdkGroup[];
}>();

const group = ref(props.groups[0]?.id ?? '');
</script>

<template>
    <TabsRoot v-model="group" class="flex flex-col gap-4">
        <TabsList
            aria-label="SDK family"
            class="inline-flex w-fit rounded-lg border bg-muted/50 p-0.5 dark:bg-muted/30"
        >
            <TabsTrigger
                v-for="item in groups"
                :key="item.id"
                :value="item.id"
                class="rounded-md px-3 py-1.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none data-[state=active]:bg-background data-[state=active]:text-foreground data-[state=active]:shadow-sm"
            >
                {{ item.label }}
            </TabsTrigger>
        </TabsList>

        <TabsContent
            v-for="item in groups"
            :key="item.id"
            :value="item.id"
            class="flex flex-col gap-4 focus-visible:outline-none"
        >
            <p class="text-sm text-muted-foreground">{{ item.summary }}</p>

            <TabsRoot :default-value="item.snippets[0]?.id">
                <TabsList
                    :aria-label="`${item.label} platform`"
                    class="relative flex gap-1 overflow-x-auto border-b"
                >
                    <TabsTrigger
                        v-for="snippet in item.snippets"
                        :key="snippet.id"
                        :value="snippet.id"
                        :data-test="`sdk-tab-${snippet.id}`"
                        class="shrink-0 px-3 pt-1 pb-2.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none data-[state=active]:text-foreground"
                    >
                        {{ snippet.label }}
                    </TabsTrigger>
                    <TabsIndicator
                        class="absolute bottom-0 left-0 h-0.5 w-(--reka-tabs-indicator-size) translate-x-(--reka-tabs-indicator-position) rounded-full bg-foreground transition-[width,translate] duration-200"
                    />
                </TabsList>

                <TabsContent
                    v-for="snippet in item.snippets"
                    :key="snippet.id"
                    :value="snippet.id"
                    class="pt-4 focus-visible:outline-none"
                >
                    <p class="mb-4 text-xs text-muted-foreground">
                        Package:
                        <code class="font-mono text-foreground">{{
                            snippet.package
                        }}</code>
                    </p>
                    <p
                        v-if="snippet.note"
                        class="mb-4 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-sm text-amber-900 dark:text-amber-200"
                    >
                        {{ snippet.note }}
                    </p>
                    <ol class="flex flex-col gap-4">
                        <li
                            v-for="(step, index) in snippet.steps"
                            :key="index"
                            class="grid grid-cols-[1.5rem_1fr] gap-x-3 gap-y-2"
                        >
                            <span
                                class="flex size-6 items-center justify-center rounded-full border font-mono text-xs text-muted-foreground"
                                aria-hidden="true"
                                >{{ index + 1 }}</span
                            >
                            <p class="self-center text-sm">{{ step.title }}</p>
                            <CodeBlock
                                class="col-start-2 min-w-0"
                                :code="step.code"
                                :language="step.language"
                            />
                        </li>
                    </ol>
                </TabsContent>
            </TabsRoot>
        </TabsContent>
    </TabsRoot>
</template>
