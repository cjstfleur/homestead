<script setup lang="ts" generic="TDocument extends DocumentSummary">
import { router } from '@inertiajs/vue3';
import { Download, Eye, Trash2 } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { documentDetails, formatUploadedAt } from '@/lib/documents';
import type { DocumentSummary } from '@/types/document';
import type { RouteDefinition } from '@/wayfinder';

const props = defineProps<{
    documents: TDocument[];
    label: string;
    emptyText: string;
    /** Where the document is removed from, such as "this project". */
    removedFrom: string;
    previewUrl: (document: TDocument) => string;
    downloadUrl: (document: TDocument) => string;
    /** The removal route; leave out when documents cannot be removed. */
    removeRoute?: (document: TDocument) => RouteDefinition<'delete'>;
    busy?: boolean;
}>();

defineSlots<{
    /** Extra lines under a document's details. */
    details?: (props: { document: TDocument }) => unknown;
}>();

const list = ref<HTMLElement>();
const pendingRemovalId = ref<number | null>(null);
const pendingRemoval = computed(
    () =>
        props.documents.find(({ id }) => id === pendingRemovalId.value) ?? null,
);
const removing = ref(false);

function remove() {
    const document = pendingRemoval.value;

    if (!document || !props.removeRoute) {
        return;
    }

    router.visit(props.removeRoute(document), {
        preserveScroll: true,
        preserveState: true,
        onStart: () => (removing.value = true),
        onFinish: () => (removing.value = false),
        onSuccess: async () => {
            pendingRemovalId.value = null;
            await nextTick();
            list.value?.focus();
        },
        onError: (errors) => {
            pendingRemovalId.value = null;
            toast.error(
                errors.document ?? 'The document could not be removed.',
            );
        },
        onHttpException: ({ status }) => {
            pendingRemovalId.value = null;
            toast.error(
                status === 403 || status === 404
                    ? 'This document is no longer available.'
                    : 'The document could not be removed. Try again.',
            );

            return false;
        },
        onNetworkError: () => {
            toast.error(
                'The document could not be removed. Check your connection and try again.',
            );

            return false;
        },
    });
}
</script>

<template>
    <div ref="list" tabindex="-1" class="outline-none">
        <ul v-if="documents.length" :aria-label="label" class="divide-y">
            <li
                v-for="document in documents"
                :key="document.id"
                class="grid gap-3 py-3 first:pt-0 last:pb-0 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
            >
                <div class="grid min-w-0 gap-1">
                    <p class="font-medium wrap-anywhere">{{ document.name }}</p>
                    <p class="text-sm wrap-anywhere text-muted-foreground">
                        {{ documentDetails(document) }}
                        <template v-if="document.uploaded_at">
                            ·
                            <time :datetime="document.uploaded_at">{{
                                formatUploadedAt(document.uploaded_at)
                            }}</time>
                        </template>
                    </p>
                    <slot name="details" :document="document" />
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="document.previewable"
                        as-child
                        variant="outline"
                        size="sm"
                    >
                        <a
                            :href="previewUrl(document)"
                            target="_blank"
                            rel="noopener noreferrer"
                            :aria-label="`Preview ${document.name} (opens in a new tab)`"
                            ><Eye /> Preview</a
                        >
                    </Button>
                    <Button as-child variant="outline" size="sm">
                        <a
                            :href="downloadUrl(document)"
                            download
                            :aria-label="`Download ${document.name}`"
                            ><Download /> Download</a
                        >
                    </Button>
                    <Button
                        v-if="removeRoute"
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="busy || removing"
                        :aria-label="`Remove ${document.name}`"
                        @click="pendingRemovalId = document.id"
                    >
                        <Trash2 /> Remove
                    </Button>
                </div>
            </li>
        </ul>
        <p v-else class="text-sm text-muted-foreground">{{ emptyText }}</p>

        <Dialog
            :open="pendingRemoval !== null"
            @update:open="
                (open) => !open && !removing && (pendingRemovalId = null)
            "
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Remove document?</DialogTitle>
                    <DialogDescription class="wrap-anywhere">
                        {{ pendingRemoval?.name }} will be permanently deleted
                        from {{ removedFrom }}. This cannot be undone.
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
