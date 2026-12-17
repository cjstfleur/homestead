<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import DocumentItems from '@/components/DocumentItems.vue';
import DocumentUpload from '@/components/DocumentUpload.vue';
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
import {
    destroy,
    download,
    preview,
    store,
} from '@/routes/properties/projects/documents';
import type { DocumentListData, DocumentSummary } from '@/types/document';

const props = defineProps<{
    propertyId: number;
    projectId: number;
    list: DocumentListData;
    href: string;
    canManage: boolean;
}>();

const filters = reactive({ ...props.list.filters });
const loading = ref(false);

watch(
    () => props.list.filters,
    (value) => Object.assign(filters, value),
);

const isFiltered = computed(() => props.list.filters.search !== '');

function documentArgs(document: DocumentSummary) {
    return [props.propertyId, props.projectId, document.id] as [
        number,
        number,
        number,
    ];
}

function loadDocuments(href: string, data?: typeof filters) {
    router.get(href, data, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
        onHttpException: ({ status }) => {
            toast.error(
                status === 403 || status === 404
                    ? 'This property or project is no longer available.'
                    : 'The documents could not be loaded. Try again.',
            );

            return false;
        },
        onNetworkError: () => {
            toast.error(
                'The documents could not be loaded. Check your connection and try again.',
            );

            return false;
        },
    });
}
</script>

<template>
    <div class="grid gap-5">
        <Card v-if="canManage">
            <CardContent>
                <DocumentUpload
                    input-id="document-upload"
                    :action="store([propertyId, projectId])"
                    :limits="list.upload"
                />
            </CardContent>
        </Card>
        <p v-else class="text-sm text-muted-foreground">
            This project is archived. Its documents remain available to view and
            download.
        </p>

        <form
            class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_11rem_auto] sm:items-end"
            aria-label="Document filters"
            @submit.prevent="loadDocuments(href, filters)"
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
                <Label for="document-sort">Sort</Label>
                <Select v-model="filters.sort">
                    <SelectTrigger id="document-sort" class="w-full min-w-0">
                        <SelectValue />
                    </SelectTrigger>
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
                    @click="loadDocuments(href)"
                >
                    Clear
                </Button>
            </div>
        </form>

        <p class="sr-only" role="status">
            {{
                loading
                    ? 'Loading documents…'
                    : `${list.documents.total} ${list.documents.total === 1 ? 'document' : 'documents'} found.`
            }}
        </p>
        <section aria-label="Document results">
            <Card :aria-busy="loading">
                <CardContent>
                    <DocumentItems
                        :documents="list.documents.data"
                        label="Documents"
                        :empty-text="
                            isFiltered
                                ? 'No documents match this search.'
                                : 'No documents yet.'
                        "
                        removed-from="this project"
                        :preview-url="
                            (document) => preview.url(documentArgs(document))
                        "
                        :download-url="
                            (document) => download.url(documentArgs(document))
                        "
                        :remove-route="
                            canManage
                                ? (document) => destroy(documentArgs(document))
                                : undefined
                        "
                        :busy="loading"
                    />
                </CardContent>
            </Card>
        </section>
        <nav
            v-if="list.documents.last_page > 1"
            aria-label="Document pagination"
            class="flex flex-wrap items-center justify-between gap-2"
        >
            <Button
                type="button"
                variant="outline"
                :disabled="!list.documents.prev_page_url || loading"
                @click="
                    list.documents.prev_page_url &&
                    loadDocuments(list.documents.prev_page_url)
                "
            >
                Previous
            </Button>
            <span class="text-sm text-muted-foreground"
                >Page {{ list.documents.current_page }} of
                {{ list.documents.last_page }}</span
            >
            <Button
                type="button"
                variant="outline"
                :disabled="!list.documents.next_page_url || loading"
                @click="
                    list.documents.next_page_url &&
                    loadDocuments(list.documents.next_page_url)
                "
            >
                Next
            </Button>
        </nav>
    </div>
</template>
