<script setup lang="ts">
import { Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import { computed, reactive, ref, watch, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
import DocumentItems from '@/components/DocumentItems.vue';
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
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import { index as propertiesIndex } from '@/routes/properties';
import { show as contractorShow } from '@/routes/properties/contractors';
import { download, index, preview } from '@/routes/properties/documents';
import { show as projectShow } from '@/routes/properties/projects';
import { show as quoteShow } from '@/routes/properties/projects/quotes';
import { show as versionShow } from '@/routes/properties/projects/quotes/versions';
import type { WorkspaceProperty } from '@/types';
import type { DocumentOwner, PropertyDocumentListData } from '@/types/document';

const props = defineProps<{
    property: WorkspaceProperty;
    documentList: PropertyDocumentListData;
}>();

const filters = reactive({ ...props.documentList.filters });
const loading = ref(false);

watch(
    () => props.documentList.filters,
    (value) => Object.assign(filters, value),
);
watchEffect(() =>
    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(props.property, {
            title: 'Documents',
            href: index(props.property.id),
        }),
    }),
);

const documents = computed(() => props.documentList.documents);
const isFiltered = computed(
    () =>
        props.documentList.filters.search !== '' ||
        props.documentList.filters.type !== 'all',
);

function ownerHref(owner: DocumentOwner): string {
    const property = props.property.id;

    if (owner.type === 'contractor') {
        return contractorShow.url([property, owner.id]);
    }

    if (owner.type === 'project') {
        return projectShow.url([property, owner.id], {
            query: { tab: 'documents' },
        });
    }

    const project = owner.project_id ?? 0;

    return owner.version_id
        ? versionShow.url([property, project, owner.id, owner.version_id])
        : quoteShow.url([property, project, owner.id]);
}

function ownerKind(owner: DocumentOwner): string {
    if (owner.type === 'contractor') {
        return 'Contractor';
    }

    if (owner.type === 'project') {
        return 'Project';
    }

    return owner.version ? `Quote, version ${owner.version}` : 'Quote request';
}

function loadDocuments(url: string, data?: typeof filters) {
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
                toast.error('Documents could not be loaded. Try again.');
            }

            return false;
        },
        onNetworkError: () => {
            toast.error(
                'Documents could not be loaded. Check your connection and try again.',
            );

            return false;
        },
    });
}
</script>

<template>
    <div class="flex w-full max-w-5xl flex-1 flex-col gap-6 p-4">
        <Head :title="`Documents · ${property.name}`" />
        <div class="grid gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">Documents</h1>
            <p class="text-sm text-muted-foreground">
                Every document of this property's projects, quotes and
                contractors. Add or remove documents from the record they belong
                to.
            </p>
        </div>

        <form
            class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_10rem_10rem_auto] lg:items-end"
            aria-label="Document filters"
            @submit.prevent="loadDocuments(index.url(property.id), filters)"
        >
            <div class="grid min-w-0 gap-2">
                <Label for="document-search">Search by file name</Label>
                <Input
                    id="document-search"
                    v-model="filters.search"
                    type="search"
                    maxlength="255"
                />
            </div>
            <div class="grid min-w-0 gap-2">
                <Label for="document-type">Belongs to</Label>
                <Select v-model="filters.type">
                    <SelectTrigger id="document-type" class="w-full min-w-0"
                        ><SelectValue
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All records</SelectItem>
                        <SelectItem value="project">Projects</SelectItem>
                        <SelectItem value="quote">Quotes</SelectItem>
                        <SelectItem value="contractor">Contractors</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid min-w-0 gap-2">
                <Label for="document-sort">Sort</Label>
                <Select v-model="filters.sort">
                    <SelectTrigger id="document-sort" class="w-full min-w-0"
                        ><SelectValue
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="newest">Newest first</SelectItem>
                        <SelectItem value="oldest">Oldest first</SelectItem>
                        <SelectItem value="name">Name A to Z</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                <Button type="submit" variant="outline" :disabled="loading"
                    >Apply</Button
                >
                <Button
                    v-if="isFiltered"
                    type="button"
                    variant="ghost"
                    :disabled="loading"
                    @click="loadDocuments(index.url(property.id))"
                >
                    Clear
                </Button>
            </div>
        </form>

        <p class="sr-only" role="status">
            {{
                loading
                    ? 'Loading documents…'
                    : `${documents.total} ${documents.total === 1 ? 'document' : 'documents'} found.`
            }}
        </p>
        <Card :aria-busy="loading">
            <CardContent>
                <DocumentItems
                    :documents="documents.data"
                    label="Documents"
                    :empty-text="
                        isFiltered
                            ? 'No documents match these filters.'
                            : 'No documents yet. Add them from a project, quote or contractor.'
                    "
                    removed-from="this property"
                    :preview-url="
                        (document) => preview.url([property.id, document.id])
                    "
                    :download-url="
                        (document) => download.url([property.id, document.id])
                    "
                    :busy="loading"
                >
                    <template #details="{ document }">
                        <p class="text-sm wrap-anywhere">
                            <span class="text-muted-foreground"
                                >{{ ownerKind(document.owner) }}:
                            </span>
                            <Link
                                :href="ownerHref(document.owner)"
                                class="rounded-sm underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >{{ document.owner.title }}</Link
                            >
                            <span
                                v-if="document.owner.project_title"
                                class="text-muted-foreground"
                            >
                                · {{ document.owner.project_title }}</span
                            >
                            <span
                                v-if="document.owner.archived"
                                class="text-muted-foreground"
                            >
                                (archived)</span
                            >
                        </p>
                    </template>
                </DocumentItems>
            </CardContent>
        </Card>
        <nav
            v-if="documents.last_page > 1 || documents.prev_page_url"
            aria-label="Document pagination"
            class="flex flex-wrap items-center justify-between gap-2"
        >
            <Button
                variant="outline"
                :disabled="!documents.prev_page_url || loading"
                @click="
                    documents.prev_page_url &&
                    loadDocuments(documents.prev_page_url)
                "
            >
                Previous
            </Button>
            <span class="text-sm text-muted-foreground"
                >Page {{ documents.current_page }} of
                {{ documents.last_page }}</span
            >
            <Button
                variant="outline"
                :disabled="!documents.next_page_url || loading"
                @click="
                    documents.next_page_url &&
                    loadDocuments(documents.next_page_url)
                "
            >
                Next
            </Button>
        </nav>
    </div>
</template>
