<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BookOpen,
    BriefcaseBusiness,
    ClipboardList,
    DoorOpen,
    FileText,
    FolderGit2,
    ListTodo,
    LayoutGrid,
    Settings2,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import PropertyMemberController from '@/actions/App/Http/Controllers/PropertyMemberController';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import PropertySwitcher from '@/components/PropertySwitcher.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useWorkspace } from '@/composables/useWorkspace';
import { dashboard } from '@/routes';
import { index as propertiesIndex } from '@/routes/properties';
import { index as contractorsIndex } from '@/routes/properties/contractors';
import { index as documentsIndex } from '@/routes/properties/documents';
import { index as projectsIndex } from '@/routes/properties/projects';
import { index as roomsIndex } from '@/routes/properties/rooms';
import { index as tasksIndex } from '@/routes/properties/tasks';
import type { NavGroup, NavItem } from '@/types';

const { currentProperty } = useWorkspace();

/**
 * Add a module link only when its route exists. Empty groups are hidden.
 */
const navGroups = computed<NavGroup[]>(() =>
    [
        {
            label: 'Workspace',
            items: [
                { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
                ...(currentProperty.value
                    ? [
                          {
                              title: 'Tasks',
                              href: tasksIndex(currentProperty.value.id),
                              icon: ListTodo,
                          },
                          {
                              title: 'Projects',
                              href: projectsIndex(currentProperty.value.id),
                              icon: ClipboardList,
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Property',
            items: currentProperty.value
                ? [
                      {
                          title: 'Rooms',
                          href: roomsIndex(currentProperty.value.id),
                          icon: DoorOpen,
                      },
                      {
                          title: 'Contractors',
                          href: contractorsIndex(currentProperty.value.id),
                          icon: BriefcaseBusiness,
                      },
                      {
                          title: 'Documents',
                          href: documentsIndex(currentProperty.value.id),
                          icon: FileText,
                      },
                  ]
                : [],
        },
        {
            label: 'Settings',
            items: [
                {
                    title: 'Properties',
                    href: propertiesIndex(),
                    icon: Settings2,
                },
                ...(currentProperty.value
                    ? [
                          {
                              title: 'Members',
                              href: PropertyMemberController.index(
                                  currentProperty.value.id,
                              ),
                              icon: Users,
                          },
                      ]
                    : []),
            ],
        },
    ].filter((group) => group.items.length > 0),
);

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/vue-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#vue',
        icon: BookOpen,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <PropertySwitcher />
        </SidebarHeader>

        <SidebarContent>
            <NavMain
                v-for="group in navGroups"
                :key="group.label"
                :label="group.label"
                :items="group.items"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
