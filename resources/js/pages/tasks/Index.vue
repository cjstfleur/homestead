<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { watchEffect } from 'vue';
import TaskList from '@/components/TaskList.vue';
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import { index } from '@/routes/properties/tasks';
import type { WorkspaceProperty } from '@/types';
import type { TaskListData } from '@/types/task';

const props = defineProps<{
    property: WorkspaceProperty;
    taskList: TaskListData;
}>();

watchEffect(() =>
    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(props.property, {
            title: 'Tasks',
            href: index(props.property.id),
        }),
    }),
);
</script>

<template>
    <div class="flex w-full max-w-5xl flex-1 flex-col gap-4 p-4">
        <Head :title="`Tasks · ${property.name}`" />
        <TaskList
            :property-id="property.id"
            :list="taskList"
            :href="index.url(property.id)"
        >
            <template #heading>
                <h1 class="text-2xl font-semibold tracking-tight">Tasks</h1>
            </template>
        </TaskList>
    </div>
</template>
