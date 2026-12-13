<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ChevronsUpDown, House, Plus, Settings2 } from '@lucide/vue';
import { toast } from 'vue-sonner';
import PropertyController from '@/actions/App/Http/Controllers/PropertyController';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useWorkspace } from '@/composables/useWorkspace';
import { index as propertiesIndex } from '@/routes/properties';

const { isMobile } = useSidebar();
const { properties, currentProperty } = useWorkspace();

const selectProperty = (value: unknown) => {
    const propertyId = Number(value);

    if (propertyId === currentProperty.value?.id) {
        return;
    }

    router.visit(PropertyController.select(propertyId), {
        onHttpException: (response) => {
            if (response.status !== 404) {
                return;
            }

            // The list came from an earlier page load and the user lost access since.
            toast.error('This property is no longer available.');
            router.reload({ only: ['workspace'] });

            return false;
        },
    });
};
</script>

<template>
    <SidebarMenu>
        <SidebarMenuItem>
            <SidebarMenuButton
                v-if="!currentProperty"
                size="lg"
                as-child
                tooltip="Add a property"
            >
                <Link :href="propertiesIndex()">
                    <div
                        class="flex aspect-square size-8 items-center justify-center rounded-lg border"
                    >
                        <Plus class="size-4" />
                    </div>
                    <div class="grid flex-1 text-left text-sm leading-tight">
                        <span class="truncate font-medium">
                            Add a property
                        </span>
                        <span class="truncate text-xs text-muted-foreground">
                            No active property
                        </span>
                    </div>
                </Link>
            </SidebarMenuButton>

            <DropdownMenu v-else>
                <DropdownMenuTrigger as-child>
                    <SidebarMenuButton
                        size="lg"
                        class="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
                    >
                        <div
                            class="flex aspect-square size-8 items-center justify-center rounded-lg border"
                        >
                            <House class="size-4" />
                        </div>
                        <div
                            class="grid flex-1 text-left text-sm leading-tight"
                        >
                            <span class="truncate font-medium">
                                {{ currentProperty.name }}
                            </span>
                            <span
                                class="truncate text-xs text-muted-foreground"
                            >
                                Current property
                            </span>
                        </div>
                        <ChevronsUpDown class="ml-auto size-4" />
                    </SidebarMenuButton>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    class="w-(--reka-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                    align="start"
                    :side="isMobile ? 'bottom' : 'right'"
                    :side-offset="4"
                >
                    <DropdownMenuLabel class="text-xs text-muted-foreground">
                        Properties
                    </DropdownMenuLabel>
                    <DropdownMenuRadioGroup
                        :model-value="String(currentProperty.id)"
                        @update:model-value="selectProperty"
                    >
                        <DropdownMenuRadioItem
                            v-for="property in properties"
                            :key="property.id"
                            :value="String(property.id)"
                        >
                            <span class="truncate">{{ property.name }}</span>
                        </DropdownMenuRadioItem>
                    </DropdownMenuRadioGroup>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem as-child>
                        <Link
                            :href="propertiesIndex()"
                            class="w-full cursor-pointer"
                        >
                            <Settings2 />
                            Manage properties
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
