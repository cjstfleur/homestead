<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Upload } from '@lucide/vue';
import { computed, ref, shallowRef, watch } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { DocumentUploadLimits } from '@/types/document';
import type { RouteDefinition } from '@/wayfinder';

const props = withDefaults(
    defineProps<{
        action: RouteDefinition<'post'>;
        limits: DocumentUploadLimits;
        inputId: string;
        label?: string;
        hint?: string;
    }>(),
    {
        label: 'Add a document',
        hint: 'Files stay private to property members.',
    },
);

const fileInputKey = ref(0);
const form = useForm<{ document: File | null }>({ document: null });
/**
 * The destination when the file was chosen. A file chosen for one record, such as
 * a quote version, is never sent to another one that replaced it meanwhile.
 */
const chosenFor = shallowRef<RouteDefinition<'post'> | null>(null);

watch(
    () => props.action.url,
    () => {
        form.reset();
        form.clearErrors();
        chosenFor.value = null;
        fileInputKey.value++;
    },
);

const accept = computed(() =>
    props.limits.extensions.map((extension) => `.${extension}`).join(','),
);
const formats = computed(() =>
    props.limits.extensions
        .filter((extension) => extension !== 'jpeg')
        .map((extension) => extension.toUpperCase())
        .join(', '),
);

function chooseFile(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;

    form.clearErrors();
    form.document = file;
    chosenFor.value = file ? props.action : null;

    if (file && file.size > props.limits.max_kilobytes * 1024) {
        form.setError(
            'document',
            `The document must not be larger than ${props.limits.max_label}.`,
        );
    }
}

function upload() {
    if (!form.document) {
        form.setError('document', 'Choose a document to upload.');

        return;
    }

    if (form.hasErrors) {
        return;
    }

    form.submit(chosenFor.value ?? props.action, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            chosenFor.value = null;
            fileInputKey.value++;
        },
        onHttpException: ({ status }) => {
            if (status === 413) {
                form.setError(
                    'document',
                    `The document is larger than the server allows. Choose a file up to ${props.limits.max_label}.`,
                );
            } else if (status === 429) {
                toast.error('Too many uploads. Wait a minute and try again.');
            } else {
                toast.error(
                    status === 403 || status === 404
                        ? 'This record is no longer available.'
                        : 'The document could not be uploaded. Try again.',
                );
            }

            return false;
        },
        onNetworkError: () => {
            toast.error(
                'The document could not be uploaded. Check your connection and try again.',
            );

            return false;
        },
    });
}
</script>

<template>
    <form class="grid gap-2" @submit.prevent="upload">
        <Label :for="inputId">{{ label }}</Label>
        <div class="flex flex-wrap items-start gap-2">
            <Input
                :id="inputId"
                :key="fileInputKey"
                type="file"
                class="min-w-0 flex-1 sm:max-w-md"
                :accept="accept"
                :disabled="form.processing"
                :aria-invalid="!!form.errors.document"
                :aria-describedby="
                    form.errors.document
                        ? `${inputId}-hint ${inputId}-error`
                        : `${inputId}-hint`
                "
                @change="chooseFile"
            />
            <Button
                type="submit"
                :disabled="form.processing || !form.document || form.hasErrors"
            >
                <Upload />
                {{
                    form.processing
                        ? form.progress?.percentage
                            ? `Uploading ${form.progress.percentage}%`
                            : 'Uploading…'
                        : 'Upload'
                }}
            </Button>
        </div>
        <p :id="`${inputId}-hint`" class="text-sm text-muted-foreground">
            {{ formats }} up to {{ limits.max_label }}. {{ hint }}
        </p>
        <InputError
            :id="`${inputId}-error`"
            role="alert"
            :message="form.errors.document"
        />
    </form>
</template>
