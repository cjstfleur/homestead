<script setup lang="ts">
import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import { Archive, Pencil } from '@lucide/vue';
import { ref, watch, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
import DocumentList from '@/components/DocumentList.vue';
import QuoteList from '@/components/QuoteList.vue';
import InputError from '@/components/InputError.vue';
import TaskList from '@/components/TaskList.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import {
    archive,
    edit,
    index,
    show,
    status,
} from '@/routes/properties/projects';
import type { WorkspaceProperty } from '@/types';
import type { DocumentListData } from '@/types/document';
import type { ProjectDetail, ProjectOption } from '@/types/project';
import type { QuoteListData } from '@/types/quote';
import type { TaskListData } from '@/types/task';

const props = defineProps<{
    property: WorkspaceProperty;
    project: ProjectDetail;
    statuses: ProjectOption[];
    taskProgress: { completed: number; total: number } | null;
    quoteCount: number;
    taskList: TaskListData | null;
    documentList: DocumentListData | null;
    quoteList: QuoteListData | null;
}>();

const tabs = ['tasks', 'quotes', 'documents'];

const statusForm = useForm({ status: props.project.status });
const archiveForm = useForm({});
const loadingTab = ref(false);

watch(
    () => props.project.status,
    (value) => {
        statusForm.status = value;
        statusForm.clearErrors();
    },
);

watchEffect(() =>
    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(
            props.property,
            {
                title: 'Projects',
                href: index(props.property.id),
            },
            {
                title: props.project.title,
                href: show([props.property.id, props.project.id]),
            },
        ),
    }),
);

function onHttpException({ status: code }: { status: number }) {
    toast.error(
        code === 403 || code === 404
            ? 'This property or project is no longer available.'
            : 'The request failed. Try again.',
    );

    return false;
}

function onNetworkError() {
    toast.error('The request failed. Check your connection and try again.');

    return false;
}

function openTab(tab: string | number) {
    const value =
        typeof tab === 'string' && tabs.includes(tab) ? tab : undefined;
    router.visit(
        show([props.property.id, props.project.id], { query: { tab: value } }),
        {
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                loadingTab.value = true;
            },
            onFinish: () => {
                loadingTab.value = false;
            },
            onHttpException,
            onNetworkError,
        },
    );
}

function saveStatus() {
    statusForm.submit(status([props.property.id, props.project.id]), {
        preserveScroll: true,
        onHttpException,
        onNetworkError,
    });
}

function archiveProject() {
    archiveForm.submit(archive([props.property.id, props.project.id]), {
        preserveScroll: true,
        onSuccess: () => document.getElementById('project-heading')?.focus(),
        onHttpException,
        onNetworkError,
    });
}
</script>

<template>
    <div class="flex w-full max-w-4xl flex-1 flex-col gap-6 p-4">
        <Head :title="project.title" />
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="grid min-w-0 gap-2">
                <h1
                    id="project-heading"
                    tabindex="-1"
                    class="text-2xl font-semibold tracking-tight wrap-anywhere"
                >
                    {{ project.title }}
                </h1>
                <div class="flex flex-wrap gap-2" aria-live="polite">
                    <Badge variant="secondary">{{
                        project.status_label
                    }}</Badge>
                    <Badge v-if="project.archived" variant="outline"
                        >Archived</Badge
                    >
                </div>
            </div>
            <div
                v-if="!project.archived"
                class="flex flex-wrap items-center gap-2"
            >
                <Button as-child variant="outline">
                    <Link :href="edit([property.id, project.id])"
                        ><Pencil /> Edit project</Link
                    >
                </Button>
                <Dialog>
                    <DialogTrigger as-child>
                        <Button type="button" variant="outline"
                            ><Archive /> Archive</Button
                        >
                    </DialogTrigger>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Archive project?</DialogTitle>
                            <DialogDescription>
                                The project will move to the archived list and
                                remain available to view.
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <DialogClose as-child>
                                <Button type="button" variant="outline"
                                    >Cancel</Button
                                >
                            </DialogClose>
                            <Button
                                type="button"
                                :disabled="archiveForm.processing"
                                @click="archiveProject"
                            >
                                {{
                                    archiveForm.processing
                                        ? 'Archiving…'
                                        : 'Archive project'
                                }}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </div>

        <p class="text-sm text-muted-foreground" aria-live="polite">
            <template v-if="taskProgress"
                >{{ taskProgress.completed }} / {{ taskProgress.total }} tasks
                completed</template
            >
            <template v-else>No tasks count toward progress yet.</template>
        </p>
        <p v-if="loadingTab" class="sr-only" role="status">
            Loading project details…
        </p>
        <Tabs
            :model-value="
                taskList
                    ? 'tasks'
                    : quoteList
                      ? 'quotes'
                      : documentList
                        ? 'documents'
                        : 'overview'
            "
            activation-mode="manual"
            :aria-busy="loadingTab"
            @update:model-value="openTab"
        >
            <TabsList aria-label="Project details">
                <TabsTrigger value="overview">Overview</TabsTrigger>
                <TabsTrigger value="tasks">Tasks</TabsTrigger>
                <TabsTrigger value="quotes">Quotes</TabsTrigger>
                <TabsTrigger value="documents">Documents</TabsTrigger>
            </TabsList>
            <TabsContent value="overview" class="grid gap-4">
                <Card>
                    <CardContent class="grid gap-5">
                        <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                            <div class="min-w-0">
                                <dt class="text-sm text-muted-foreground">
                                    Room or area
                                </dt>
                                <dd class="font-medium wrap-anywhere">
                                    {{ project.room?.name ?? 'Whole property'
                                    }}{{
                                        project.room?.archived
                                            ? ' (archived)'
                                            : ''
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-sm text-muted-foreground">
                                    Priority
                                </dt>
                                <dd class="font-medium">
                                    {{ project.priority_label }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-sm text-muted-foreground">
                                    Target budget
                                </dt>
                                <dd class="font-medium">
                                    {{
                                        project.budget === null
                                            ? 'Not set'
                                            : `${project.currency} ${project.budget}`
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-sm text-muted-foreground">
                                    Quotes
                                </dt>
                                <dd class="font-medium">
                                    {{
                                        quoteCount === 1
                                            ? '1 quote'
                                            : `${quoteCount} quotes`
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-sm text-muted-foreground">
                                    Target dates
                                </dt>
                                <dd class="grid gap-1 text-sm">
                                    <span
                                        >Start:
                                        <time
                                            v-if="project.target_start_date"
                                            :datetime="
                                                project.target_start_date
                                            "
                                            >{{
                                                project.target_start_date
                                            }}</time
                                        ><template v-else
                                            >Not set</template
                                        ></span
                                    >
                                    <span
                                        >End:
                                        <time
                                            v-if="project.target_end_date"
                                            :datetime="project.target_end_date"
                                            >{{ project.target_end_date }}</time
                                        ><template v-else
                                            >Not set</template
                                        ></span
                                    >
                                </dd>
                            </div>
                        </dl>
                        <form
                            v-if="!project.archived"
                            class="grid gap-2 border-t pt-4"
                            @submit.prevent="saveStatus"
                        >
                            <Label for="project-status">Change status</Label>
                            <div class="flex flex-wrap items-center gap-2">
                                <Select v-model="statusForm.status">
                                    <SelectTrigger
                                        id="project-status"
                                        class="w-full sm:w-52"
                                        :aria-invalid="
                                            !!statusForm.errors.status
                                        "
                                        :aria-describedby="
                                            statusForm.errors.status
                                                ? 'project-status-error'
                                                : undefined
                                        "
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="option in statuses"
                                            :key="option.value"
                                            :value="option.value"
                                        >
                                            {{ option.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <Button
                                    type="submit"
                                    variant="outline"
                                    :disabled="
                                        statusForm.processing ||
                                        statusForm.status === project.status
                                    "
                                >
                                    {{
                                        statusForm.processing
                                            ? 'Saving…'
                                            : 'Save status'
                                    }}
                                </Button>
                            </div>
                            <InputError
                                id="project-status-error"
                                role="alert"
                                :message="statusForm.errors.status"
                            />
                        </form>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent class="grid gap-4">
                        <div class="grid gap-1">
                            <h2 class="font-semibold">Scope</h2>
                            <p
                                class="text-sm wrap-anywhere whitespace-pre-wrap text-muted-foreground"
                            >
                                {{ project.scope ?? 'No scope added.' }}
                            </p>
                        </div>
                        <div class="grid gap-1">
                            <h2 class="font-semibold">Notes</h2>
                            <p
                                class="text-sm wrap-anywhere whitespace-pre-wrap text-muted-foreground"
                            >
                                {{ project.notes ?? 'No notes added.' }}
                            </p>
                        </div>
                    </CardContent>
                </Card>
            </TabsContent>
            <TabsContent value="tasks">
                <TaskList
                    v-if="taskList"
                    :property-id="property.id"
                    :project-id="project.id"
                    :list="taskList"
                    :href="
                        show.url([property.id, project.id], {
                            query: { tab: 'tasks' },
                        })
                    "
                    :can-create="!project.archived"
                />
            </TabsContent>
            <TabsContent value="quotes">
                <QuoteList
                    v-if="quoteList"
                    :property-id="property.id"
                    :project-id="project.id"
                    :list="quoteList"
                    :href="
                        show.url([property.id, project.id], {
                            query: { tab: 'quotes' },
                        })
                    "
                    :can-create="!project.archived"
                />
            </TabsContent>
            <TabsContent value="documents">
                <DocumentList
                    v-if="documentList"
                    :property-id="property.id"
                    :project-id="project.id"
                    :list="documentList"
                    :href="
                        show.url([property.id, project.id], {
                            query: { tab: 'documents' },
                        })
                    "
                    :can-manage="!project.archived"
                />
            </TabsContent>
        </Tabs>
    </div>
</template>
