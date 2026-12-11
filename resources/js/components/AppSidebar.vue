<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Bell,
    Bug,
    Check,
    ChevronsUpDown,
    FolderGit2,
    FolderKanban,
    KeyRound,
    Plus,
    Radio,
    Settings2,
    Tag,
    Users,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';

import AppLogo from '@/components/AppLogo.vue';
import NavUser from '@/components/NavUser.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { index as channelsIndex } from '@/routes/channels';
import { index as membersIndex } from '@/routes/members';
import {
    create as projectsCreate,
    index as projectsIndex,
} from '@/routes/projects';
import { index as alertsIndex } from '@/routes/projects/alerts';
import { index as issuesIndex } from '@/routes/projects/issues';
import { index as keysIndex } from '@/routes/projects/keys';
import { index as releasesIndex } from '@/routes/projects/releases';
import { edit as settingsEdit } from '@/routes/projects/settings';
import type { Workspace } from '@/types/rustybar';

type Item = { title: string; href: string; icon: LucideIcon; exact?: boolean };

const LAST_PROJECT_KEY = 'rustybar:last-project';

const page = usePage();
const { isMobile, state } = useSidebar();
const { isCurrentUrl } = useCurrentUrl();

const workspace = computed(() => page.props.workspace as Workspace | null);
const remembered = ref<number | null>(null);

onMounted(() => {
    try {
        const value = Number(window.localStorage.getItem(LAST_PROJECT_KEY));
        remembered.value = Number.isFinite(value) && value > 0 ? value : null;
    } catch {
        remembered.value = null;
    }
});

// The project nav stays on the organization pages. It shows the project
// of the current page, else the last project, else the only project.
const project = computed(() => {
    const ws = workspace.value;

    if (!ws) {
        return null;
    }

    if (ws.project) {
        return ws.project;
    }

    return (
        ws.projects.find((item) => item.id === remembered.value) ??
        (ws.projects.length === 1 ? ws.projects[0] : null)
    );
});

watch(
    () => workspace.value?.project?.id,
    (id) => {
        if (!id) {
            return;
        }

        remembered.value = id;

        try {
            window.localStorage.setItem(LAST_PROJECT_KEY, String(id));
        } catch {
            // Private windows can refuse storage. The nav still works.
        }
    },
    { immediate: true },
);

const projectItems = computed<Item[]>(() => {
    if (!project.value) {
        return [];
    }

    const id = project.value.id;

    return [
        { title: 'Issues', href: issuesIndex(id).url, icon: Bug },
        { title: 'Releases', href: releasesIndex(id).url, icon: Tag },
        { title: 'Alerts', href: alertsIndex(id).url, icon: Bell },
        { title: 'Keys', href: keysIndex(id).url, icon: KeyRound },
        { title: 'Settings', href: settingsEdit(id).url, icon: Settings2 },
    ];
});

const organizationItems: Item[] = [
    {
        title: 'Projects',
        href: projectsIndex().url,
        icon: FolderKanban,
        exact: true,
    },
    { title: 'Members', href: membersIndex().url, icon: Users },
    { title: 'Channels', href: channelsIndex().url, icon: Radio },
];

function isActive(item: Item): boolean {
    return item.exact
        ? isCurrentUrl(item.href)
        : isCurrentUrl(item.href, undefined, true);
}

const canCreateProject = computed(() =>
    ['owner', 'admin'].includes(workspace.value?.organization.role ?? ''),
);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="projectsIndex().url">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
                <SidebarMenuItem v-if="workspace">
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <SidebarMenuButton
                                class="data-[state=open]:bg-sidebar-accent"
                                tooltip="Switch project"
                                data-test="project-switcher"
                            >
                                <FolderGit2 />
                                <span class="min-w-0 flex-1 truncate">{{
                                    project?.name ?? 'Choose a project'
                                }}</span>
                                <ChevronsUpDown
                                    class="ml-auto size-4 opacity-60"
                                />
                            </SidebarMenuButton>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            class="w-(--reka-dropdown-menu-trigger-width) min-w-56"
                            :side="
                                isMobile
                                    ? 'bottom'
                                    : state === 'collapsed'
                                      ? 'right'
                                      : 'bottom'
                            "
                            align="start"
                        >
                            <DropdownMenuLabel
                                class="text-xs font-normal text-muted-foreground"
                            >
                                {{ workspace.organization.name }}
                            </DropdownMenuLabel>
                            <DropdownMenuItem
                                v-for="item in workspace.projects"
                                :key="item.id"
                                as-child
                            >
                                <Link
                                    :href="issuesIndex(item.id).url"
                                    class="flex items-center gap-2"
                                >
                                    <span class="min-w-0 flex-1 truncate">{{
                                        item.name
                                    }}</span>
                                    <Check
                                        v-if="item.id === project?.id"
                                        class="size-4"
                                    />
                                </Link>
                            </DropdownMenuItem>
                            <template v-if="canCreateProject">
                                <DropdownMenuSeparator />
                                <DropdownMenuItem as-child>
                                    <Link
                                        :href="projectsCreate().url"
                                        class="flex items-center gap-2"
                                    >
                                        <Plus class="size-4" /> New project
                                    </Link>
                                </DropdownMenuItem>
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <SidebarGroup v-if="projectItems.length" class="px-2 py-0">
                <SidebarGroupLabel>Project</SidebarGroupLabel>
                <SidebarMenu>
                    <SidebarMenuItem
                        v-for="item in projectItems"
                        :key="item.title"
                    >
                        <SidebarMenuButton
                            as-child
                            :is-active="isActive(item)"
                            :tooltip="item.title"
                        >
                            <Link :href="item.href">
                                <component :is="item.icon" />
                                <span>{{ item.title }}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>

            <SidebarGroup class="px-2 py-0">
                <SidebarGroupLabel>{{
                    workspace?.organization.name ?? 'Organization'
                }}</SidebarGroupLabel>
                <SidebarMenu>
                    <SidebarMenuItem
                        v-for="item in organizationItems"
                        :key="item.title"
                    >
                        <SidebarMenuButton
                            as-child
                            :is-active="isActive(item)"
                            :tooltip="item.title"
                        >
                            <Link :href="item.href">
                                <component :is="item.icon" />
                                <span>{{ item.title }}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
