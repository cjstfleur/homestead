<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import { show as projectShow } from '@/routes/properties/projects';
import { create, edit, index, store, update } from '@/routes/properties/tasks';
import type { WorkspaceProperty } from '@/types';
import type { TaskOption, TaskSummary } from '@/types/task';

const props = defineProps<{
    property: WorkspaceProperty;
    task: {
        id: number;
        title: string;
        description: string | null;
        status: TaskSummary['status'];
        priority: string | null;
        project_id: number | null;
        room_id: number | null;
        assignee_id: number | null;
        due_date: string | null;
    } | null;
    contextProject: { id: number; title: string } | null;
    defaultProjectId: number | null;
    projects: TaskOption[];
    rooms: TaskOption[];
    assignees: TaskOption[];
    statuses: TaskOption[];
    priorities: TaskOption[];
}>();

const form = useForm({
    title: props.task?.title ?? '',
    description: props.task?.description ?? '',
    status: props.task?.status ?? 'todo',
    priority: props.task?.priority ?? 'none',
    project_id: String(
        (props.task ? props.task.project_id : props.defaultProjectId) ?? 'none',
    ),
    room_id: String(props.task?.room_id ?? 'none'),
    assignee_id: String(props.task?.assignee_id ?? 'none'),
    due_date: props.task?.due_date ?? '',
});
const formElement = ref<HTMLFormElement>();
const heading = computed(() => (props.task ? 'Edit task' : 'New task'));
const context = computed(() => ({
    query: { from_project: props.contextProject?.id },
}));
const back = computed(() =>
    props.contextProject
        ? projectShow([props.property.id, props.contextProject.id], {
              query: { tab: 'tasks' },
          })
        : index(props.property.id),
);

const fields = computed<
    {
        key: 'status' | 'priority' | 'project_id' | 'room_id' | 'assignee_id';
        label: string;
        options: TaskOption[];
    }[]
>(() => [
    { key: 'status', label: 'Status', options: props.statuses },
    {
        key: 'priority',
        label: 'Priority',
        options: [{ value: 'none', label: 'No priority' }, ...props.priorities],
    },
    {
        key: 'project_id',
        label: 'Project',
        options: [
            { value: 'none', label: 'Standalone task' },
            ...props.projects,
        ],
    },
    {
        key: 'room_id',
        label: 'Room or area',
        options: [{ value: 'none', label: 'No room or area' }, ...props.rooms],
    },
    {
        key: 'assignee_id',
        label: 'Assignee',
        options: [{ value: 'none', label: 'Unassigned' }, ...props.assignees],
    },
]);

watchEffect(() =>
    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(
            props.property,
            { title: props.contextProject?.title ?? 'Tasks', href: back.value },
            {
                title: heading.value,
                href: props.task
                    ? edit([props.property.id, props.task.id], context.value)
                    : create(props.property.id, context.value),
            },
        ),
    }),
);

function save() {
    const endpoint = props.task
        ? update([props.property.id, props.task.id], context.value)
        : store(props.property.id, context.value);

    form.transform(({ status, ...data }) => ({
        ...data,
        ...(props.task?.status === status ? {} : { status }),
        priority: data.priority === 'none' ? null : data.priority,
        project_id: data.project_id === 'none' ? null : data.project_id,
        room_id: data.room_id === 'none' ? null : data.room_id,
        assignee_id: data.assignee_id === 'none' ? null : data.assignee_id,
    })).submit(endpoint, {
        onError: async () => {
            await nextTick();
            formElement.value
                ?.querySelector<HTMLElement>('[aria-invalid="true"]')
                ?.focus();
        },
        onHttpException: ({ status }) => {
            toast.error(
                status === 403 || status === 404
                    ? 'This property or task is no longer available.'
                    : 'The task could not be saved. Try again.',
            );
            return false;
        },
        onNetworkError: () => {
            toast.error(
                'The task could not be saved. Check your connection and try again.',
            );
            return false;
        },
    });
}
</script>

<template>
    <div class="flex w-full max-w-3xl flex-1 flex-col gap-5 p-4">
        <Head :title="heading" />
        <h1 class="text-2xl font-semibold tracking-tight">{{ heading }}</h1>
        <Card>
            <CardContent>
                <form
                    ref="formElement"
                    class="grid gap-5"
                    novalidate
                    @submit.prevent="save"
                >
                    <div class="grid gap-2">
                        <Label for="task-title">Title</Label>
                        <Input
                            id="task-title"
                            v-model="form.title"
                            maxlength="255"
                            required
                            :aria-invalid="!!form.errors.title"
                            :aria-describedby="
                                form.errors.title
                                    ? 'task-title-error'
                                    : undefined
                            "
                        />
                        <InputError
                            id="task-title-error"
                            role="alert"
                            :message="form.errors.title"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="task-description">Description</Label>
                        <Textarea
                            id="task-description"
                            v-model="form.description"
                            rows="4"
                            maxlength="20000"
                            :aria-invalid="!!form.errors.description"
                            :aria-describedby="
                                form.errors.description
                                    ? 'task-description-error'
                                    : undefined
                            "
                        />
                        <InputError
                            id="task-description-error"
                            role="alert"
                            :message="form.errors.description"
                        />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div
                            v-for="field in fields"
                            :key="field.key"
                            class="grid min-w-0 gap-2"
                        >
                            <Label :for="`task-${field.key}`">{{
                                field.label
                            }}</Label>
                            <Select v-model="form[field.key]">
                                <SelectTrigger
                                    :id="`task-${field.key}`"
                                    class="w-full min-w-0"
                                    :aria-invalid="!!form.errors[field.key]"
                                    :aria-describedby="
                                        form.errors[field.key]
                                            ? `task-${field.key}-error`
                                            : undefined
                                    "
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="option in field.options"
                                        :key="option.value"
                                        :value="option.value"
                                    >
                                        {{ option.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError
                                :id="`task-${field.key}-error`"
                                role="alert"
                                :message="form.errors[field.key]"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="task-due-date">Due date</Label>
                            <Input
                                id="task-due-date"
                                v-model="form.due_date"
                                type="date"
                                :aria-invalid="!!form.errors.due_date"
                                :aria-describedby="
                                    form.errors.due_date
                                        ? 'task-due-date-error'
                                        : undefined
                                "
                            />
                            <InputError
                                id="task-due-date-error"
                                role="alert"
                                :message="form.errors.due_date"
                            />
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button type="submit" :disabled="form.processing">
                            {{ form.processing ? 'Saving…' : 'Save task' }}
                        </Button>
                        <Button as-child variant="outline"
                            ><Link :href="back">Cancel</Link></Button
                        >
                    </div>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
