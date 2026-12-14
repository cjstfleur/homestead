<script setup lang="ts">
import { Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { reactive, ref, watch, watchEffect } from 'vue';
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
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import { index as propertiesIndex } from '@/routes/properties';
import { create, index, show } from '@/routes/properties/projects';
import type { WorkspaceProperty } from '@/types';
import type { ProjectOption, ProjectSummary } from '@/types/project';

const props = defineProps<{
    property: WorkspaceProperty;
    projects: {
        data: ProjectSummary[];
        current_page: number;
        last_page: number;
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    filters: { search: string; status: string; archive: string; sort: string };
    statuses: ProjectOption[];
}>();

const filters = reactive({ ...props.filters });
const loading = ref(false);

watch(
    () => props.filters,
    (value) => Object.assign(filters, value),
);
watchEffect(() =>
    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(props.property, {
            title: 'Projects',
            href: index(props.property.id),
        }),
    }),
);

function loadProjects(url: string, data?: typeof props.filters) {
    router.get(url, data, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
        onHttpException: ({ status }) => {
            if (status === 403 || status === 404) {
                toast.error('This property is no longer available.');
                router.visit(propertiesIndex());
            } else {
                toast.error('Projects could not be loaded. Try again.');
            }

            return false;
        },
        onNetworkError: () => {
            toast.error(
                'Projects could not be loaded. Check your connection and try again.',
            );

            return false;
        },
    });
}
</script>

<template>
    <div class="flex w-full max-w-5xl flex-1 flex-col gap-6 p-4">
        <Head :title="`Projects · ${property.name}`" />
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold tracking-tight">Projects</h1>
            <Button as-child>
                <Link :href="create(property.id)">
                    <Plus />
                    New project
                </Link>
            </Button>
        </div>

        <form
            class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_10rem_8rem_8rem_auto] lg:items-end"
            @submit.prevent="loadProjects(index.url(property.id), filters)"
        >
            <div class="grid gap-2">
                <Label for="project-search">Search by title</Label>
                <Input
                    id="project-search"
                    v-model="filters.search"
                    type="search"
                    maxlength="255"
                />
            </div>
            <div class="grid gap-2">
                <Label for="project-status-filter">Status</Label>
                <Select v-model="filters.status">
                    <SelectTrigger id="project-status-filter" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All statuses</SelectItem>
                        <SelectItem
                            v-for="status in statuses"
                            :key="status.value"
                            :value="status.value"
                        >
                            {{ status.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid gap-2">
                <Label for="project-archive-filter">Visibility</Label>
                <Select v-model="filters.archive">
                    <SelectTrigger id="project-archive-filter" class="w-full"
                        ><SelectValue
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="active">Active</SelectItem>
                        <SelectItem value="archived">Archived</SelectItem>
                        <SelectItem value="all">All projects</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid gap-2">
                <Label for="project-sort">Sort by title</Label>
                <Select v-model="filters.sort">
                    <SelectTrigger id="project-sort" class="w-full"
                        ><SelectValue
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="asc">A to Z</SelectItem>
                        <SelectItem value="desc">Z to A</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <Button
                type="submit"
                variant="outline"
                class="justify-self-start"
                :disabled="loading"
            >
                Apply
            </Button>
        </form>

        <p class="sr-only" role="status">
            {{ loading ? 'Loading projects…' : '' }}
        </p>
        <Card class="gap-0 py-0" :aria-busy="loading">
            <ul
                v-if="projects.data.length"
                aria-label="Projects"
                class="divide-y"
            >
                <li
                    v-for="project in projects.data"
                    :key="project.id"
                    class="grid gap-2 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-center sm:gap-4"
                >
                    <div class="min-w-0">
                        <Link
                            :href="show([property.id, project.id])"
                            class="rounded-sm font-medium wrap-anywhere underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            {{ project.title }}
                        </Link>
                        <p class="text-sm wrap-anywhere text-muted-foreground">
                            {{ project.room?.name ?? 'Whole property'
                            }}{{ project.room?.archived ? ' (archived)' : '' }}
                            <span aria-hidden="true"> · </span
                            ><span class="sr-only">, </span
                            >{{ project.priority_label }} priority
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <Badge variant="secondary">{{
                            project.status_label
                        }}</Badge>
                        <Badge v-if="project.archived" variant="outline"
                            >Archived</Badge
                        >
                    </div>
                    <p class="text-sm text-muted-foreground sm:text-right">
                        {{
                            project.budget === null
                                ? 'No target budget'
                                : `${project.currency} ${project.budget}`
                        }}
                    </p>
                </li>
            </ul>
            <p v-else class="px-4 py-6 text-sm text-muted-foreground">
                {{
                    props.filters.search || props.filters.status !== 'all'
                        ? 'No projects match these filters.'
                        : props.filters.archive === 'archived'
                          ? 'No archived projects yet.'
                          : 'No projects here yet.'
                }}
            </p>
        </Card>
        <nav
            v-if="projects.last_page > 1 || projects.prev_page_url"
            aria-label="Project pagination"
            class="flex flex-wrap items-center justify-between gap-2"
        >
            <Button
                variant="outline"
                :disabled="!projects.prev_page_url || loading"
                @click="
                    projects.prev_page_url &&
                    loadProjects(projects.prev_page_url)
                "
            >
                Previous
            </Button>
            <span class="text-sm text-muted-foreground"
                >Page {{ projects.current_page }} of
                {{ projects.last_page }}</span
            >
            <Button
                variant="outline"
                :disabled="!projects.next_page_url || loading"
                @click="
                    projects.next_page_url &&
                    loadProjects(projects.next_page_url)
                "
            >
                Next
            </Button>
        </nav>
    </div>
</template>
