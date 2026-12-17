<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { Archive, Pencil } from '@lucide/vue';
import { computed, nextTick, ref, useTemplateRef, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
import DocumentItems from '@/components/DocumentItems.vue';
import DocumentUpload from '@/components/DocumentUpload.vue';
import QuoteRow from '@/components/QuoteRow.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import { archive, edit, index, show } from '@/routes/properties/contractors';
import {
    destroy as destroyDocument,
    store as storeDocument,
} from '@/routes/properties/contractors/documents';
import {
    download as downloadDocument,
    preview as previewDocument,
} from '@/routes/properties/documents';
import { show as projectShow } from '@/routes/properties/projects';
import { index as quotesIndex } from '@/routes/properties/quotes';
import type { WorkspaceProperty } from '@/types';
import type { ContractorDetail } from '@/types/contractor';
import type { ContractorDocuments } from '@/types/document';
import type { ContractorRelated } from '@/types/quote';

const props = defineProps<{
    property: WorkspaceProperty;
    contractor: ContractorDetail;
    related: ContractorRelated;
    documents: ContractorDocuments;
}>();

const heading = useTemplateRef<HTMLHeadingElement>('heading');
const archiveDialog = ref(false);
const archiveForm = useForm({});

const contactDetails = computed(() =>
    [
        { label: 'Contact person', value: props.contractor.contact_name },
        { label: 'Phone', value: props.contractor.phone },
        { label: 'Email', value: props.contractor.email },
        {
            label: 'Website',
            value: props.contractor.website,
            href: props.contractor.website,
        },
    ].filter(({ value }) => value),
);
const verificationRecords = computed(() => [
    {
        label: 'License',
        details: props.contractor.license_details,
        date: props.contractor.license_verified_on,
    },
    {
        label: 'Insurance',
        details: props.contractor.insurance_details,
        date: props.contractor.insurance_verified_on,
    },
]);

watchEffect(() =>
    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(
            props.property,
            { title: 'Contractors', href: index(props.property.id) },
            {
                title: props.contractor.business_name,
                href: show([props.property.id, props.contractor.id]),
            },
        ),
    }),
);

function archiveContractor() {
    archiveForm.submit(archive([props.property.id, props.contractor.id]), {
        preserveScroll: true,
        onSuccess: () => {
            archiveDialog.value = false;
            void nextTick(() => heading.value?.focus());
        },
        onHttpException: ({ status }) => {
            toast.error(
                status === 403 || status === 404
                    ? 'This property or contractor is no longer available.'
                    : 'The contractor could not be archived. Try again.',
            );

            return false;
        },
        onNetworkError: () => {
            toast.error(
                'The contractor could not be archived. Check your connection and try again.',
            );

            return false;
        },
    });
}
</script>

<template>
    <div class="flex w-full max-w-4xl flex-1 flex-col gap-6 p-4">
        <Head :title="contractor.business_name" />
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="grid min-w-0 gap-2">
                <h1
                    ref="heading"
                    tabindex="-1"
                    class="text-2xl font-semibold tracking-tight wrap-anywhere"
                >
                    {{ contractor.business_name }}
                </h1>
                <p
                    v-if="contractor.trade"
                    class="text-sm wrap-anywhere text-muted-foreground"
                >
                    {{ contractor.trade }}
                </p>
                <Badge v-if="contractor.archived_at" variant="outline"
                    >Archived</Badge
                >
            </div>
            <div v-if="!contractor.archived_at" class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <Link :href="edit([property.id, contractor.id])">
                        <Pencil /> Edit contractor
                    </Link>
                </Button>
                <Dialog v-model:open="archiveDialog">
                    <DialogTrigger as-child>
                        <Button type="button" variant="outline"
                            ><Archive /> Archive</Button
                        >
                    </DialogTrigger>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Archive contractor?</DialogTitle>
                            <DialogDescription>
                                The contractor will move to the archived list.
                                Contact and verification records will remain
                                available.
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
                                @click="archiveContractor"
                            >
                                {{
                                    archiveForm.processing
                                        ? 'Archiving…'
                                        : 'Archive contractor'
                                }}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </header>
        <div class="grid items-start gap-4 md:grid-cols-2">
            <Card>
                <CardHeader><CardTitle>Contact details</CardTitle></CardHeader>
                <CardContent>
                    <dl v-if="contactDetails.length" class="grid gap-3">
                        <div
                            v-for="{ label, value, href } in contactDetails"
                            :key="label"
                            class="grid gap-1"
                        >
                            <dt class="text-sm text-muted-foreground">
                                {{ label }}
                            </dt>
                            <dd class="text-sm wrap-anywhere">
                                <a
                                    v-if="href"
                                    :href="href"
                                    class="underline underline-offset-4"
                                    >{{ value }}</a
                                >
                                <template v-else>{{ value }}</template>
                            </dd>
                        </div>
                    </dl>
                    <p v-else class="text-sm text-muted-foreground">
                        No contact details recorded.
                    </p>
                </CardContent>
            </Card>
            <Card>
                <CardHeader
                    ><CardTitle
                        >Homeowner verification records</CardTitle
                    ></CardHeader
                >
                <CardContent>
                    <dl class="grid gap-4">
                        <div
                            v-for="{
                                label,
                                details,
                                date,
                            } in verificationRecords"
                            :key="label"
                            class="grid gap-1"
                        >
                            <dt class="text-sm font-medium">{{ label }}</dt>
                            <dd
                                v-if="details"
                                class="text-sm wrap-anywhere whitespace-pre-wrap"
                            >
                                {{ details }}
                            </dd>
                            <dd class="text-sm text-muted-foreground">
                                <template v-if="date"
                                    >Verification date
                                    <time :datetime="date">{{
                                        date
                                    }}</time></template
                                >
                                <template v-else
                                    >No verification date recorded.</template
                                >
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>
            <Card class="md:col-span-2">
                <CardHeader>
                    <CardTitle id="contractor-documents-title"
                        >License and insurance documents</CardTitle
                    >
                </CardHeader>
                <CardContent class="grid gap-5">
                    <DocumentUpload
                        v-if="documents.can_manage"
                        input-id="contractor-document-upload"
                        :action="storeDocument([property.id, contractor.id])"
                        :limits="documents.upload"
                        hint="Add licenses, insurance certificates and other credentials. Files stay private to property members."
                    />
                    <p v-else class="text-sm text-muted-foreground">
                        This contractor is archived. Their documents remain
                        available to view and download.
                    </p>
                    <DocumentItems
                        :documents="documents.documents"
                        label="License and insurance documents"
                        empty-text="No license or insurance documents yet."
                        removed-from="this contractor's profile"
                        :preview-url="
                            (document) =>
                                previewDocument.url([property.id, document.id])
                        "
                        :download-url="
                            (document) =>
                                downloadDocument.url([property.id, document.id])
                        "
                        :remove-route="
                            documents.can_manage
                                ? (document) =>
                                      destroyDocument([
                                          property.id,
                                          contractor.id,
                                          document.id,
                                      ])
                                : undefined
                        "
                    />
                </CardContent>
            </Card>
            <Card>
                <CardHeader><CardTitle>Projects</CardTitle></CardHeader>
                <CardContent>
                    <ul v-if="related.projects.length" class="grid gap-3">
                        <li
                            v-for="project in related.projects"
                            :key="project.id"
                            class="grid gap-1"
                        >
                            <Link
                                :href="
                                    projectShow([property.id, project.id], {
                                        query: { tab: 'quotes' },
                                    })
                                "
                                class="w-fit max-w-full text-sm font-medium wrap-anywhere underline underline-offset-4"
                                >{{ project.title }}</Link
                            >
                            <p class="text-sm text-muted-foreground">
                                {{ project.status_label
                                }}{{ project.archived ? ' · archived' : '' }} ·
                                {{
                                    project.quote_count === 1
                                        ? '1 quote'
                                        : `${project.quote_count} quotes`
                                }}
                            </p>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        No projects with quotes from this contractor yet.
                    </p>
                </CardContent>
            </Card>
            <Card>
                <CardHeader><CardTitle>Recent quotes</CardTitle></CardHeader>
                <CardContent class="grid gap-4">
                    <ul v-if="related.quotes.length" class="grid gap-4">
                        <li v-for="quote in related.quotes" :key="quote.id">
                            <QuoteRow
                                :property-id="property.id"
                                :quote="quote"
                                show-project
                                :show-contractor="false"
                            />
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        No quotes from this contractor yet. Request one from a
                        project's Quotes tab.
                    </p>
                    <Link
                        v-if="related.quote_count > related.quotes.length"
                        :href="
                            quotesIndex(property.id, {
                                query: { contractor: contractor.id },
                            })
                        "
                        class="w-fit text-sm underline underline-offset-4"
                        >View all {{ related.quote_count }} quotes</Link
                    >
                </CardContent>
            </Card>
            <Card
                v-if="contractor.rating || contractor.notes"
                class="md:col-span-2"
            >
                <CardHeader><CardTitle>Personal notes</CardTitle></CardHeader>
                <CardContent class="grid gap-2 text-sm">
                    <p v-if="contractor.rating">
                        Personal rating {{ contractor.rating }} out of 5
                    </p>
                    <p
                        v-if="contractor.notes"
                        class="wrap-anywhere whitespace-pre-wrap"
                    >
                        {{ contractor.notes }}
                    </p>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
