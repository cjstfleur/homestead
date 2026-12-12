<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    FolderGit2,
    House,
    LayoutGrid,
    Settings2,
} from '@lucide/vue';
import { computed } from 'vue';
import PropertyController from '@/actions/App/Http/Controllers/PropertyController';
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
import { dashboard } from '@/routes';
import { index as propertiesIndex } from '@/routes/properties';
import type { NavGroup, NavItem } from '@/types';

const page = usePage();
const currentProperty = computed(
    () => page.props.workspace?.currentProperty ?? null,
);

/**
 * Links that belong to the current property are built only when there is one.
 * Add a module link here only when its route exists. Empty groups are hidden.
 */
const navGroups = computed<NavGroup[]>(() => {
    const property = currentProperty.value;

    const groups: NavGroup[] = [
        {
            label: 'Workspace',
            items: [
                { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
                ...(property
                    ? [
                          {
                              title: 'Overview',
                              href: PropertyController.show(property.id),
                              icon: House,
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Property',
            items: [],
        },
        {
            label: 'Settings',
            items: [
                {
                    title: 'Properties',
                    href: propertiesIndex(),
                    icon: Settings2,
                },
            ],
        },
    ];

    return groups.filter((group) => group.items.length > 0);
});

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
