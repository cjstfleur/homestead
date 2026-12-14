<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { create, edit, status } from '@/routes/properties/tasks';
import type { TaskListData, TaskOption, TaskSummary } from '@/types/task';

const props = withDefaults(
    defineProps<{
        propertyId: number;
        list: TaskListData;
        href: string;
        projectId?: number;
        canCreate?: boolean;
    }>(),
    { canCreate: true },
);

const filters = reactive({ ...props.list.filters });
const loading = ref(false);
const pendingTask = ref<number | null>(null);
const results = ref<HTMLElement>();

watch(
    () => props.list.filters,
    (value) => Object.assign(filters, value),
);

const fields = computed<
    {
        key: keyof TaskListData['filters'];
        label: string;
        options: TaskOption[];
    }[]
>(() => [
    {
        key: 'status',
        label: 'Status',
        options: [
            { value: 'all', label: 'All statuses' },
            ...props.list.statuses,
        ],
    },
    ...(props.projectId === undefined
        ? [
              {
                  key: 'project' as const,
                  label: 'Project',
                  options: [
                      { value: 'all', label: 'All projects' },
                      { value: 'none', label: 'Standalone tasks' },
                      ...props.list.projects,
                  ],
              },
          ]
        : []),
    {
        key: 'room',
        label: 'Room or area',
        options: [
            { value: 'all', label: 'All rooms and areas' },
            { value: 'none', label: 'No room or area' },
            ...props.list.rooms,
        ],
    },
    {
        key: 'priority',
        label: 'Priority',
        options: [
            { value: 'all', label: 'All priorities' },
            { value: 'none', label: 'No priority' },
            ...props.list.priorities,
        ],
    },
    {
        key: 'due',
        label: 'Due date',
        options: [
            { value: 'all', label: 'Any due date' },
            { value: 'overdue', label: 'Overdue' },
            { value: 'today', label: 'Due today' },
            { value: 'upcoming', label: 'After today' },
            { value: 'none', label: 'No due date' },
        ],
    },
    {
        key: 'sort',
        label: 'Sort by title',
        options: [
            { value: 'asc', label: 'A to Z' },
            { value: 'desc', label: 'Z to A' },
        ],
    },
]);

const context = computed(() => ({ query: { from_project: props.projectId } }));
const isFiltered = computed(
    () =>
        props.list.filters.search !== '' ||
        fields.value.some(
            ({ key }) => key !== 'sort' && props.list.filters[key] !== 'all',
        ),
);
const busy = computed(() => loading.value || pendingTask.value !== null);

function onHttpException({ status: code }: { status: number }) {
    toast.error(
        code === 403 || code === 404
            ? 'This property or task is no longer available.'
            : 'The task request failed. Try again.',
    );
    return false;
}

function onNetworkError() {
    toast.error(
        'The task request failed. Check your connection and try again.',
    );
    return false;
}

function loadTasks(href: string, data?: typeof filters) {
    router.get(href, data, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            loading.value = true;
        },
        onFinish: () => {
            loading.value = false;
        },
        onHttpException,
        onNetworkError,
    });
}

function toggleCompletion(task: TaskSummary) {
    if (busy.value) {
        return;
    }

    router.visit(status([props.propertyId, task.id]), {
        data: { status: task.status === 'completed' ? 'todo' : 'completed' },
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            pendingTask.value = task.id;
        },
        onFinish: () => {
            pendingTask.value = null;
        },
        onSuccess: async () => {
            await nextTick();
            if (!props.list.tasks.data.some(({ id }) => id === task.id)) {
                results.value?.focus();
            }
        },
        onError: () => {
            toast.error('The task status could not be saved.');
        },
        onHttpException,
        onNetworkError,
    });
}
</script>

<template>
    <div class="grid gap-5">
        <div
            v-if="$slots.heading || canCreate"
            class="flex flex-wrap items-center justify-between gap-3"
        >
            <slot name="heading" />
            <Button v-if="canCreate" as-child class="ms-auto">
                <Link :href="create(propertyId, context)">
                    <Plus />
                    New task
                </Link>
            </Button>
        </div>

        <form
            class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
            aria-label="Task filters"
            @submit.prevent="loadTasks(href, filters)"
        >
            <div class="grid min-w-0 gap-2">
                <Label for="task-search">Search by title</Label>
                <Input
                    id="task-search"
                    v-model="filters.search"
                    type="search"
                    maxlength="255"
                />
            </div>
            <div
                v-for="field in fields"
                :key="field.key"
                class="grid min-w-0 gap-2"
            >
                <Label :for="`task-filter-${field.key}`">{{
                    field.label
                }}</Label>
                <Select v-model="filters[field.key]">
                    <SelectTrigger
                        :id="`task-filter-${field.key}`"
                        class="w-full min-w-0"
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
            </div>
            <div class="flex flex-wrap items-end gap-2">
                <Button type="submit" variant="outline" :disabled="busy"
                    >Apply filters</Button
                >
                <Button
                    v-if="isFiltered"
                    type="button"
                    variant="ghost"
                    :disabled="busy"
                    @click="loadTasks(href)"
                >
                    Clear filters
                </Button>
            </div>
        </form>

        <p class="sr-only" role="status">
            {{
                loading
                    ? 'Loading tasks…'
                    : `${list.tasks.data.length} tasks on this page`
            }}
        </p>
        <section ref="results" tabindex="-1" aria-label="Task results">
            <Card class="gap-0 py-0" :aria-busy="busy">
                <ul
                    v-if="list.tasks.data.length"
                    aria-label="Tasks"
                    class="divide-y"
                >
                    <li
                        v-for="task in list.tasks.data"
                        :key="task.id"
                        class="grid gap-3 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start"
                    >
                        <div class="grid min-w-0 gap-1">
                            <Link
                                :href="edit([propertyId, task.id], context)"
                                class="w-fit max-w-full rounded-sm font-medium wrap-anywhere underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                {{ task.title }}
                            </Link>
                            <p
                                v-if="
                                    projectId === undefined ||
                                    task.room ||
                                    task.assignee
                                "
                                class="text-sm wrap-anywhere text-muted-foreground"
                            >
                                {{
                                    [
                                        projectId === undefined
                                            ? (task.project ?? 'Standalone') +
                                              (task.project_archived
                                                  ? ' (archived)'
                                                  : '')
                                            : null,
                                        task.room
                                            ? task.room +
                                              (task.room_archived
                                                  ? ' (archived)'
                                                  : '')
                                            : null,
                                        task.assignee,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}
                            </p>
                            <p class="text-sm text-muted-foreground">
                                <template v-if="task.due_date"
                                    >Due
                                    <time :datetime="task.due_date">{{
                                        task.due_date
                                    }}</time></template
                                >
                                <template v-else>No due date</template>
                                <template v-if="task.priority_label">
                                    ·
                                    {{ task.priority_label }} priority</template
                                >
                            </p>
                            <div class="flex flex-wrap gap-1">
                                <Badge variant="secondary">{{
                                    task.status_label
                                }}</Badge>
                                <Badge v-if="task.overdue" variant="outline"
                                    >Overdue</Badge
                                >
                            </div>
                        </div>
                        <Button
                            v-if="task.status !== 'cancelled'"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="justify-self-start aria-disabled:opacity-50"
                            :aria-disabled="busy"
                            :aria-label="`${task.status === 'completed' ? 'Reopen' : 'Complete'} ${task.title}`"
                            @click="toggleCompletion(task)"
                        >
                            {{
                                pendingTask === task.id
                                    ? 'Saving…'
                                    : task.status === 'completed'
                                      ? 'Reopen'
                                      : 'Complete'
                            }}
                        </Button>
                    </li>
                </ul>
                <p v-else class="px-4 py-6 text-sm text-muted-foreground">
                    {{
                        isFiltered
                            ? 'No tasks match these filters.'
                            : 'No tasks here yet.'
                    }}
                </p>
            </Card>
        </section>
        <nav
            v-if="list.tasks.last_page > 1"
            aria-label="Task pagination"
            class="flex flex-wrap items-center justify-between gap-2"
        >
            <Button
                type="button"
                variant="outline"
                :disabled="!list.tasks.prev_page_url || busy"
                @click="
                    list.tasks.prev_page_url &&
                    loadTasks(list.tasks.prev_page_url)
                "
            >
                Previous
            </Button>
            <span class="text-sm text-muted-foreground"
                >Page {{ list.tasks.current_page }} of
                {{ list.tasks.last_page }}</span
            >
            <Button
                type="button"
                variant="outline"
                :disabled="!list.tasks.next_page_url || busy"
                @click="
                    list.tasks.next_page_url &&
                    loadTasks(list.tasks.next_page_url)
                "
            >
                Next
            </Button>
        </nav>
    </div>
</template>
