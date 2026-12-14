<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Download, Eye, Trash2, Upload } from '@lucide/vue';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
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
} from '@/components/ui/dialog';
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
const fileInputKey = ref(0);
const results = ref<HTMLElement>();
const pendingRemoval = ref<DocumentSummary | null>(null);
const removing = ref(false);
const uploadForm = useForm<{ document: File | null }>({ document: null });

watch(
    () => props.list.filters,
    (value) => Object.assign(filters, value),
);

const accept = computed(() =>
    props.list.upload.extensions.map((extension) => `.${extension}`).join(','),
);
const formats = computed(() =>
    props.list.upload.extensions
        .filter((extension) => extension !== 'jpeg')
        .map((extension) => extension.toUpperCase())
        .join(', '),
);
const isFiltered = computed(() => props.list.filters.search !== '');
const busy = computed(
    () => loading.value || removing.value || uploadForm.processing,
);
const dateFormat = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

function documentArgs(document: DocumentSummary) {
    return [props.propertyId, props.projectId, document.id] as [
        number,
        number,
        number,
    ];
}

function formatSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const units = ['KB', 'MB', 'GB'];
    let size = bytes / 1024;
    let unit = 0;

    while (size >= 1024 && unit < units.length - 1) {
        size /= 1024;
        unit++;
    }

    return `${size.toFixed(size < 10 ? 1 : 0)} ${units[unit]}`;
}

function fileType(document: DocumentSummary): string {
    const extension = document.name.split('.').pop();

    return extension ? extension.toUpperCase() : document.mime_type;
}

function onHttpException({ status }: { status: number }) {
    if (status === 413) {
        uploadForm.setError(
            'document',
            `The document is larger than the server allows. Choose a file up to ${props.list.upload.max_label}.`,
        );
    } else if (status === 429) {
        toast.error('Too many uploads. Wait a minute and try again.');
    } else {
        toast.error(
            status === 403 || status === 404
                ? 'This property, project or document is no longer available.'
                : 'The document request failed. Try again.',
        );
    }

    return false;
}

function onNetworkError() {
    toast.error(
        'The document request failed. Check your connection and try again.',
    );

    return false;
}

function chooseFile(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;

    uploadForm.clearErrors();
    uploadForm.document = file;

    if (file && file.size > props.list.upload.max_kilobytes * 1024) {
        uploadForm.setError(
            'document',
            `The document must not be larger than ${props.list.upload.max_label}.`,
        );
    }
}

function upload() {
    if (!uploadForm.document) {
        uploadForm.setError('document', 'Choose a document to upload.');

        return;
    }

    if (uploadForm.hasErrors) {
        return;
    }

    uploadForm.submit(store([props.propertyId, props.projectId]), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            uploadForm.reset();
            fileInputKey.value++;
        },
        onHttpException,
        onNetworkError,
    });
}

function loadDocuments(href: string, data?: typeof filters) {
    router.get(href, data, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
        onHttpException,
        onNetworkError,
    });
}

function remove() {
    const document = pendingRemoval.value;

    if (!document) {
        return;
    }

    router.visit(destroy(documentArgs(document)), {
        preserveScroll: true,
        preserveState: true,
        onStart: () => (removing.value = true),
        onFinish: () => (removing.value = false),
        onSuccess: async () => {
            pendingRemoval.value = null;
            await nextTick();
            results.value?.focus();
        },
        onError: (errors) => {
            pendingRemoval.value = null;
            toast.error(
                errors.document ?? 'The document could not be removed.',
            );
        },
        onHttpException,
        onNetworkError,
    });
}
</script>

<template>
    <div class="grid gap-5">
        <Card v-if="canManage">
            <CardContent>
                <form class="grid gap-2" @submit.prevent="upload">
                    <Label for="document-upload">Add a document</Label>
                    <div class="flex flex-wrap items-start gap-2">
                        <Input
                            id="document-upload"
                            :key="fileInputKey"
                            type="file"
                            class="min-w-0 flex-1 sm:max-w-md"
                            :accept="accept"
                            :disabled="uploadForm.processing"
                            :aria-invalid="!!uploadForm.errors.document"
                            :aria-describedby="
                                uploadForm.errors.document
                                    ? 'document-upload-hint document-upload-error'
                                    : 'document-upload-hint'
                            "
                            @change="chooseFile"
                        />
                        <Button
                            type="submit"
                            :disabled="
                                uploadForm.processing ||
                                !uploadForm.document ||
                                uploadForm.hasErrors
                            "
                        >
                            <Upload />
                            {{
                                uploadForm.processing
                                    ? uploadForm.progress?.percentage
                                        ? `Uploading ${uploadForm.progress.percentage}%`
                                        : 'Uploading…'
                                    : 'Upload'
                            }}
                        </Button>
                    </div>
                    <p
                        id="document-upload-hint"
                        class="text-sm text-muted-foreground"
                    >
                        {{ formats }} up to {{ list.upload.max_label }}. Files
                        stay private to property members.
                    </p>
                    <InputError
                        id="document-upload-error"
                        role="alert"
                        :message="uploadForm.errors.document"
                    />
                </form>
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
                <Button type="submit" variant="outline" :disabled="busy"
                    >Apply</Button
                >
                <Button
                    v-if="isFiltered"
                    type="button"
                    variant="ghost"
                    :disabled="busy"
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
        <section ref="results" tabindex="-1" aria-label="Document results">
            <Card class="gap-0 py-0" :aria-busy="busy">
                <ul
                    v-if="list.documents.data.length"
                    aria-label="Documents"
                    class="divide-y"
                >
                    <li
                        v-for="document in list.documents.data"
                        :key="document.id"
                        class="grid gap-3 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
                    >
                        <div class="grid min-w-0 gap-1">
                            <p class="font-medium wrap-anywhere">
                                {{ document.name }}
                            </p>
                            <p
                                class="text-sm wrap-anywhere text-muted-foreground"
                            >
                                {{
                                    [
                                        fileType(document),
                                        formatSize(document.size),
                                        document.uploaded_by ?? 'Former member',
                                    ].join(' · ')
                                }}
                                <template v-if="document.uploaded_at">
                                    ·
                                    <time :datetime="document.uploaded_at">{{
                                        dateFormat.format(
                                            new Date(document.uploaded_at),
                                        )
                                    }}</time>
                                </template>
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="document.previewable"
                                as-child
                                variant="outline"
                                size="sm"
                            >
                                <a
                                    :href="preview.url(documentArgs(document))"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    :aria-label="`Preview ${document.name} (opens in a new tab)`"
                                    ><Eye /> Preview</a
                                >
                            </Button>
                            <Button as-child variant="outline" size="sm">
                                <a
                                    :href="download.url(documentArgs(document))"
                                    download
                                    :aria-label="`Download ${document.name}`"
                                    ><Download /> Download</a
                                >
                            </Button>
                            <Button
                                v-if="canManage"
                                type="button"
                                variant="outline"
                                size="sm"
                                :disabled="busy"
                                :aria-label="`Remove ${document.name}`"
                                @click="pendingRemoval = document"
                            >
                                <Trash2 /> Remove
                            </Button>
                        </div>
                    </li>
                </ul>
                <p v-else class="px-4 py-6 text-sm text-muted-foreground">
                    {{
                        isFiltered
                            ? 'No documents match this search.'
                            : 'No documents yet.'
                    }}
                </p>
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
                :disabled="!list.documents.prev_page_url || busy"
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
                :disabled="!list.documents.next_page_url || busy"
                @click="
                    list.documents.next_page_url &&
                    loadDocuments(list.documents.next_page_url)
                "
            >
                Next
            </Button>
        </nav>

        <Dialog
            :open="pendingRemoval !== null"
            @update:open="
                (open) => !open && !removing && (pendingRemoval = null)
            "
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Remove document?</DialogTitle>
                    <DialogDescription class="wrap-anywhere">
                        {{ pendingRemoval?.name }} will be permanently deleted
                        from this project. This cannot be undone.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="removing"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="removing"
                        @click="remove"
                    >
                        {{ removing ? 'Removing…' : 'Remove document' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
