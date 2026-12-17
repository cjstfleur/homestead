<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { FilePenLine, History, Pencil, TriangleAlert } from '@lucide/vue';
import { computed, watchEffect } from 'vue';
import DocumentItems from '@/components/DocumentItems.vue';
import DocumentUpload from '@/components/DocumentUpload.vue';
import QuoteAcceptDialog from '@/components/QuoteAcceptDialog.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import { show as contractorShow } from '@/routes/properties/contractors';
import {
    download as downloadDocument,
    preview as previewDocument,
} from '@/routes/properties/documents';
import {
    index as projectsIndex,
    show as projectShow,
} from '@/routes/properties/projects';
import { edit, show } from '@/routes/properties/projects/quotes';
import {
    destroy as destroyDocument,
    store as storeRequestDocument,
} from '@/routes/properties/projects/quotes/documents';
import {
    create as createVersion,
    show as showVersion,
} from '@/routes/properties/projects/quotes/versions';
import { store as storeVersionDocument } from '@/routes/properties/projects/quotes/versions/documents';
import type { WorkspaceProperty } from '@/types';
import type { DocumentSummary, QuoteDocuments } from '@/types/document';
import type { QuoteAcceptances, QuoteDetail } from '@/types/quote';

const props = defineProps<{
    property: WorkspaceProperty;
    project: { id: number; title: string; archived: boolean };
    quote: QuoteDetail;
    acceptance: QuoteAcceptances;
    documents: QuoteDocuments;
}>();

const estimate = computed(() => props.quote.estimate);
const historical = computed(
    () => estimate.value !== null && !estimate.value.current,
);
const currentVersion = computed(() =>
    props.quote.versions.find(({ current }) => current),
);
const terms = computed(() =>
    estimate.value
        ? [
              { label: 'Deposit terms', value: estimate.value.deposit_terms },
              { label: 'Payment terms', value: estimate.value.payment_terms },
              { label: 'Warranty', value: estimate.value.warranty },
              ...estimate.value.coverage.map((entry) => ({
                  label: entry.label,
                  value: entry.value_label,
              })),
              { label: 'Scope', value: estimate.value.scope },
              { label: 'Exclusions', value: estimate.value.exclusions },
          ]
        : [],
);
/** This quote's acceptance that is a work package's current commitment, if any. */
const commitment = computed(() =>
    props.acceptance.acceptances.find(({ current }) => current),
);
const acceptedVersionIds = computed(
    () =>
        new Set(props.acceptance.acceptances.map(({ version }) => version.id)),
);
const canAccept = computed(
    () =>
        !props.project.archived &&
        estimate.value !== null &&
        estimate.value.current &&
        !['declined', 'withdrawn'].includes(props.quote.status) &&
        commitment.value?.version.id !== estimate.value.id,
);
const itemTotals = computed(() => estimate.value?.item_totals ?? null);
const linesWithoutAmount = computed(() => {
    const count = itemTotals.value?.lines_without_amount ?? 0;

    return count === 1
        ? '1 line has no amount and is not included in the line items total.'
        : `${count} lines have no amount and are not included in the line items total.`;
});
const recordedAt = computed(() =>
    estimate.value?.recorded_at
        ? formatTimestamp(estimate.value.recorded_at)
        : null,
);

const versionDocuments = computed(() => props.documents.version);

function previewUrl(document: DocumentSummary): string {
    return previewDocument.url([props.property.id, document.id]);
}

function downloadUrl(document: DocumentSummary): string {
    return downloadDocument.url([props.property.id, document.id]);
}

function removeRoute(document: DocumentSummary) {
    return destroyDocument([
        props.property.id,
        props.project.id,
        props.quote.id,
        document.id,
    ]);
}

function formatTimestamp(timestamp: string): string {
    return new Date(timestamp).toLocaleString();
}

watchEffect(() =>
    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(
            props.property,
            { title: 'Projects', href: projectsIndex(props.property.id) },
            {
                title: props.project.title,
                href: projectShow([props.property.id, props.project.id], {
                    query: { tab: 'quotes' },
                }),
            },
            {
                title: props.quote.title,
                href: show([
                    props.property.id,
                    props.project.id,
                    props.quote.id,
                ]),
            },
            ...(estimate.value && historical.value
                ? [
                      {
                          title: `Version ${estimate.value.version}`,
                          href: showVersion([
                              props.property.id,
                              props.project.id,
                              props.quote.id,
                              estimate.value.id,
                          ]),
                      },
                  ]
                : []),
        ),
    }),
);
</script>

<template>
    <div class="flex w-full max-w-4xl flex-1 flex-col gap-6 p-4">
        <Head
            :title="
                historical && estimate
                    ? `${quote.title} · version ${estimate.version}`
                    : quote.title
            "
        />
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="grid min-w-0 gap-2">
                <h1 class="text-2xl font-semibold tracking-tight wrap-anywhere">
                    {{ quote.title }}
                </h1>
                <p class="text-sm wrap-anywhere text-muted-foreground">
                    <Link
                        :href="
                            contractorShow([property.id, quote.contractor.id])
                        "
                        class="underline underline-offset-4"
                        >{{ quote.contractor.name }}</Link
                    ><template v-if="quote.contractor.archived">
                        (archived)</template
                    >
                    ·
                    <Link
                        :href="
                            projectShow([property.id, project.id], {
                                query: { tab: 'quotes' },
                            })
                        "
                        class="underline underline-offset-4"
                        >{{ project.title }}</Link
                    ><template v-if="project.archived"> (archived)</template>
                </p>
                <div class="flex flex-wrap gap-2">
                    <Badge variant="secondary">{{ quote.status_label }}</Badge>
                    <Badge v-if="quote.expiry === 'expired'" variant="outline"
                        >Expired {{ quote.expires_on }}</Badge
                    >
                    <Badge
                        v-else-if="quote.expiry === 'expiring'"
                        variant="outline"
                        >Expires {{ quote.expires_on }}</Badge
                    >
                </div>
            </div>
            <div v-if="!project.archived" class="flex flex-wrap gap-2">
                <QuoteAcceptDialog
                    v-if="canAccept && estimate"
                    :property-id="property.id"
                    :project-id="project.id"
                    :quote-id="quote.id"
                    :contractor="quote.contractor.name"
                    :version="estimate"
                    :packages="acceptance.packages"
                    :expired="acceptance.expired"
                />
                <Button v-if="estimate" variant="outline" as-child>
                    <Link
                        :href="
                            createVersion([property.id, project.id, quote.id])
                        "
                    >
                        <FilePenLine />
                        Revise estimate
                    </Link>
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="edit([property.id, project.id, quote.id])">
                        <Pencil />
                        Edit quote
                    </Link>
                </Button>
            </div>
        </header>

        <Alert v-if="historical && estimate && currentVersion">
            <History class="size-4" />
            <AlertTitle
                >You are viewing version {{ estimate.version }}, an earlier
                version.</AlertTitle
            >
            <AlertDescription>
                <p>
                    It is shown exactly as recorded. The current estimate is
                    version {{ currentVersion.version }}:
                    <span class="tabular-nums"
                        >{{ currentVersion.currency }}
                        {{ currentVersion.amount }}</span
                    >.
                    <Link
                        :href="show([property.id, project.id, quote.id])"
                        class="text-foreground underline underline-offset-4"
                        >View current version</Link
                    >
                </p>
            </AlertDescription>
        </Alert>

        <div class="grid items-start gap-4 md:grid-cols-2">
            <Card>
                <CardHeader><CardTitle>Request</CardTitle></CardHeader>
                <CardContent class="grid gap-4">
                    <dl class="grid gap-3">
                        <div class="grid gap-1">
                            <dt class="text-sm text-muted-foreground">
                                Request date
                            </dt>
                            <dd class="text-sm">
                                <time
                                    v-if="quote.requested_on"
                                    :datetime="quote.requested_on"
                                    >{{ quote.requested_on }}</time
                                >
                                <template v-else>Not recorded</template>
                            </dd>
                        </div>
                        <div class="grid gap-1">
                            <dt class="text-sm text-muted-foreground">Notes</dt>
                            <dd
                                class="text-sm wrap-anywhere whitespace-pre-wrap"
                            >
                                {{ quote.notes ?? 'No notes added.' }}
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <div class="flex flex-wrap items-center gap-2">
                        <CardTitle>{{
                            estimate
                                ? `Estimate · version ${estimate.version}`
                                : 'Estimate'
                        }}</CardTitle>
                        <Badge
                            v-if="estimate"
                            :variant="
                                estimate.current ? 'secondary' : 'outline'
                            "
                            >{{
                                estimate.current ? 'Current' : 'Earlier version'
                            }}</Badge
                        >
                        <Badge
                            v-if="
                                estimate && acceptedVersionIds.has(estimate.id)
                            "
                            variant="secondary"
                            >Accepted</Badge
                        >
                    </div>
                </CardHeader>
                <CardContent>
                    <dl v-if="estimate" class="grid gap-3">
                        <div class="grid gap-1">
                            <dt class="text-sm text-muted-foreground">
                                Quoted amount
                            </dt>
                            <dd class="text-lg font-semibold tabular-nums">
                                {{ estimate.currency }} {{ estimate.amount }}
                            </dd>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-1">
                                <dt class="text-sm text-muted-foreground">
                                    Received
                                </dt>
                                <dd class="text-sm">
                                    <time :datetime="estimate.received_on">{{
                                        estimate.received_on
                                    }}</time>
                                </dd>
                            </div>
                            <div class="grid gap-1">
                                <dt class="text-sm text-muted-foreground">
                                    Valid until
                                </dt>
                                <dd class="text-sm">
                                    <time
                                        v-if="estimate.expires_on"
                                        :datetime="estimate.expires_on"
                                        >{{ estimate.expires_on }}</time
                                    >
                                    <template v-else>Not stated</template>
                                    <template
                                        v-if="
                                            estimate.current &&
                                            quote.expiry === 'expired'
                                        "
                                    >
                                        (expired)</template
                                    >
                                    <template
                                        v-else-if="
                                            estimate.current &&
                                            quote.expiry === 'expiring'
                                        "
                                    >
                                        (expires soon)</template
                                    >
                                </dd>
                            </div>
                            <div class="grid gap-1">
                                <dt class="text-sm text-muted-foreground">
                                    Estimated duration
                                </dt>
                                <dd class="text-sm wrap-anywhere">
                                    {{
                                        estimate.estimated_duration ??
                                        'Not stated'
                                    }}
                                </dd>
                            </div>
                            <div class="grid gap-1">
                                <dt class="text-sm text-muted-foreground">
                                    Estimated start
                                </dt>
                                <dd class="text-sm">
                                    <time
                                        v-if="estimate.estimated_start_on"
                                        :datetime="estimate.estimated_start_on"
                                        >{{ estimate.estimated_start_on }}</time
                                    >
                                    <template v-else>Not stated</template>
                                </dd>
                            </div>
                        </div>
                        <p
                            v-if="recordedAt"
                            class="text-sm text-muted-foreground"
                        >
                            Recorded {{ recordedAt }}. Recorded versions cannot
                            be changed; a revision records a new version.
                        </p>
                    </dl>
                    <div v-else class="grid gap-3">
                        <p class="text-sm text-muted-foreground">
                            No price yet. Record the price when the contractor
                            gives a verbal or written estimate.
                        </p>
                        <Button v-if="!project.archived" as-child class="w-fit">
                            <Link
                                :href="
                                    edit([property.id, project.id, quote.id])
                                "
                                >Record price</Link
                            >
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <Card
                v-if="estimate && estimate.items.length > 0"
                class="md:col-span-2"
            >
                <CardHeader><CardTitle>Line items</CardTitle></CardHeader>
                <CardContent class="grid gap-4">
                    <Alert v-if="itemTotals?.difference">
                        <TriangleAlert />
                        <AlertTitle
                            >Line items differ from the quoted
                            amount</AlertTitle
                        >
                        <AlertDescription>
                            <p>
                                Line items add up to
                                <span class="tabular-nums"
                                    >{{ estimate.currency }}
                                    {{ itemTotals.sum }}</span
                                >; the quoted amount is
                                <span class="tabular-nums"
                                    >{{ estimate.currency }}
                                    {{ estimate.amount }}</span
                                >, a difference of
                                <span class="tabular-nums"
                                    >{{ estimate.currency }}
                                    {{ itemTotals.difference }}</span
                                >
                                {{
                                    itemTotals.sum_exceeds_total
                                        ? 'over'
                                        : 'under'
                                }}
                                the quote. The quoted amount is the recorded
                                total.
                            </p>
                            <p v-if="itemTotals.lines_without_amount">
                                {{ linesWithoutAmount }}
                            </p>
                        </AlertDescription>
                    </Alert>
                    <Table>
                        <TableCaption class="sr-only"
                            >Line items of version {{ estimate.version }}, in
                            {{ estimate.currency }}</TableCaption
                        >
                        <TableHeader>
                            <TableRow>
                                <TableHead class="w-full"
                                    >Description</TableHead
                                >
                                <TableHead class="text-right"
                                    >Quantity</TableHead
                                >
                                <TableHead class="text-right"
                                    >Unit cost ({{
                                        estimate.currency
                                    }})</TableHead
                                >
                                <TableHead class="text-right"
                                    >Amount ({{ estimate.currency }})</TableHead
                                >
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="item in estimate.items"
                                :key="item.id"
                            >
                                <TableCell
                                    class="min-w-48 wrap-anywhere whitespace-pre-wrap"
                                    >{{
                                        item.description ?? 'No description'
                                    }}</TableCell
                                >
                                <TableCell class="text-right tabular-nums">{{
                                    item.quantity ?? '—'
                                }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    item.unit_cost ?? '—'
                                }}</TableCell>
                                <TableCell class="text-right tabular-nums">
                                    <template v-if="item.amount !== null"
                                        >{{ item.amount
                                        }}<span
                                            v-if="item.amount_calculated"
                                            class="block text-xs text-muted-foreground"
                                            >calculated</span
                                        ></template
                                    >
                                    <template v-else>No amount</template>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                        <TableFooter>
                            <TableRow>
                                <TableCell colspan="3"
                                    >Line items total</TableCell
                                >
                                <TableCell class="text-right tabular-nums">{{
                                    itemTotals?.sum ?? 'No amounts'
                                }}</TableCell>
                            </TableRow>
                            <TableRow>
                                <TableCell colspan="3">Quoted amount</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    estimate.amount
                                }}</TableCell>
                            </TableRow>
                        </TableFooter>
                    </Table>
                    <p
                        v-if="
                            !itemTotals?.difference &&
                            itemTotals?.lines_without_amount
                        "
                        class="text-sm text-muted-foreground"
                    >
                        {{ linesWithoutAmount }}
                    </p>
                </CardContent>
            </Card>

            <Card v-if="estimate" class="md:col-span-2">
                <CardHeader><CardTitle>Terms</CardTitle></CardHeader>
                <CardContent>
                    <dl class="grid gap-4 sm:grid-cols-2">
                        <div
                            v-for="term in terms"
                            :key="term.label"
                            class="grid content-start gap-1"
                        >
                            <dt class="text-sm text-muted-foreground">
                                {{ term.label }}
                            </dt>
                            <dd
                                class="text-sm wrap-anywhere whitespace-pre-wrap"
                            >
                                {{ term.value ?? 'Not stated' }}
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <Card v-if="versionDocuments" class="md:col-span-2">
                <CardHeader>
                    <div class="flex flex-wrap items-center gap-2">
                        <CardTitle
                            >Estimate documents · version
                            {{ versionDocuments.version }}</CardTitle
                        >
                        <Badge
                            :variant="
                                versionDocuments.kept === 'earlier'
                                    ? 'outline'
                                    : 'secondary'
                            "
                            >{{
                                versionDocuments.kept === 'earlier'
                                    ? 'Earlier version'
                                    : 'Current'
                            }}</Badge
                        >
                    </div>
                </CardHeader>
                <CardContent class="grid gap-5">
                    <p
                        v-if="project.archived"
                        class="text-sm text-muted-foreground"
                    >
                        This project is archived. Its documents remain available
                        to view and download.
                    </p>
                    <p
                        v-else-if="versionDocuments.kept === 'earlier'"
                        class="text-sm text-muted-foreground"
                    >
                        These are the originals recorded with version
                        {{ versionDocuments.version }}. Documents of earlier
                        versions are kept as recorded.
                    </p>
                    <p
                        v-else-if="versionDocuments.kept === 'accepted'"
                        class="text-sm text-muted-foreground"
                    >
                        Version {{ versionDocuments.version }} has been
                        accepted, so its documents are kept as recorded. Record
                        a revision to add documents.
                    </p>
                    <DocumentUpload
                        v-if="versionDocuments.can_upload"
                        :key="versionDocuments.id"
                        input-id="version-document-upload"
                        :label="`Add a document to version ${versionDocuments.version}`"
                        :action="
                            storeVersionDocument([
                                property.id,
                                project.id,
                                quote.id,
                                versionDocuments.id,
                            ])
                        "
                        :limits="documents.upload"
                        hint="Add the contractor's written estimate or other originals for this version. A revision keeps its own documents, and earlier versions keep theirs."
                    />
                    <DocumentItems
                        :documents="versionDocuments.documents"
                        :label="`Documents of version ${versionDocuments.version}`"
                        :empty-text="`No documents recorded with version ${versionDocuments.version}.`"
                        :removed-from="`version ${versionDocuments.version}`"
                        :preview-url="previewUrl"
                        :download-url="downloadUrl"
                        :remove-route="
                            versionDocuments.can_remove
                                ? removeRoute
                                : undefined
                        "
                    />
                </CardContent>
            </Card>

            <Card class="md:col-span-2">
                <CardHeader>
                    <CardTitle>Request documents</CardTitle>
                </CardHeader>
                <CardContent class="grid gap-5">
                    <DocumentUpload
                        v-if="documents.request.can_upload"
                        input-id="request-document-upload"
                        label="Add a request document"
                        :action="
                            storeRequestDocument([
                                property.id,
                                project.id,
                                quote.id,
                            ])
                        "
                        :limits="documents.upload"
                        hint="Plans, photos or specifications shared with the contractor. They stay with the quote when prices arrive."
                    />
                    <DocumentItems
                        :documents="documents.request.documents"
                        label="Request documents"
                        empty-text="No request documents yet."
                        removed-from="this quote"
                        :preview-url="previewUrl"
                        :download-url="downloadUrl"
                        :remove-route="
                            documents.request.can_remove
                                ? removeRoute
                                : undefined
                        "
                    />
                </CardContent>
            </Card>

            <Card v-if="quote.versions.length > 0" class="md:col-span-2">
                <CardHeader>
                    <CardTitle id="quote-acceptance-title"
                        >Acceptance</CardTitle
                    >
                </CardHeader>
                <CardContent class="grid gap-4">
                    <p v-if="commitment" class="text-sm">
                        Version {{ commitment.version.version }} is the current
                        commitment for
                        <span class="font-medium wrap-anywhere">{{
                            commitment.work_package.name
                        }}</span
                        >:
                        <span class="tabular-nums"
                            >{{ commitment.version.currency }}
                            {{ commitment.version.amount }}</span
                        >, accepted
                        <time :datetime="commitment.accepted_at">{{
                            formatTimestamp(commitment.accepted_at)
                        }}</time
                        >. Accepting records a commitment, not a payment.
                    </p>
                    <p
                        v-else-if="acceptance.acceptances.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No version of this quote has been accepted.
                        <template v-if="canAccept"
                            >Accept the current version to commit to it for a
                            work package.</template
                        >
                    </p>
                    <p v-else class="text-sm text-muted-foreground">
                        This quote is not a current commitment. Its earlier
                        acceptances were replaced.
                    </p>
                    <Alert
                        v-if="
                            commitment &&
                            currentVersion &&
                            commitment.version.id !== currentVersion.id
                        "
                    >
                        <TriangleAlert />
                        <AlertTitle
                            >Version {{ currentVersion.version }} is not
                            accepted</AlertTitle
                        >
                        <AlertDescription>
                            <p>
                                The commitment stays at version
                                {{ commitment.version.version }} until you
                                accept the revision.
                            </p>
                        </AlertDescription>
                    </Alert>
                    <ol
                        v-if="acceptance.acceptances.length > 0"
                        aria-labelledby="quote-acceptance-title"
                        class="grid divide-y"
                    >
                        <li
                            v-for="entry in acceptance.acceptances"
                            :key="entry.id"
                            class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 first:pt-0 last:pb-0"
                        >
                            <div class="grid min-w-0 gap-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Link
                                        :href="
                                            showVersion([
                                                property.id,
                                                project.id,
                                                quote.id,
                                                entry.version.id,
                                            ])
                                        "
                                        class="rounded-sm font-medium underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        >Version
                                        {{ entry.version.version }}</Link
                                    >
                                    <span class="text-sm wrap-anywhere"
                                        >for {{ entry.work_package.name }}</span
                                    >
                                    <Badge
                                        :variant="
                                            entry.current
                                                ? 'secondary'
                                                : 'outline'
                                        "
                                        >{{
                                            entry.current
                                                ? 'Current commitment'
                                                : 'Replaced'
                                        }}</Badge
                                    >
                                </div>
                                <p class="text-sm text-muted-foreground">
                                    Accepted
                                    <time :datetime="entry.accepted_at">{{
                                        formatTimestamp(entry.accepted_at)
                                    }}</time
                                    ><template v-if="entry.replaced_at">
                                        · replaced
                                        <time :datetime="entry.replaced_at">{{
                                            formatTimestamp(entry.replaced_at)
                                        }}</time></template
                                    >
                                </p>
                            </div>
                            <p class="font-medium tabular-nums">
                                {{ entry.version.currency }}
                                {{ entry.version.amount }}
                            </p>
                        </li>
                    </ol>
                </CardContent>
            </Card>

            <Card v-if="quote.versions.length > 0" class="md:col-span-2">
                <CardHeader>
                    <CardTitle id="quote-history-title"
                        >Version history</CardTitle
                    >
                </CardHeader>
                <CardContent>
                    <ol
                        aria-labelledby="quote-history-title"
                        class="grid divide-y"
                    >
                        <li
                            v-for="entry in quote.versions"
                            :key="entry.id"
                            class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 first:pt-0 last:pb-0"
                        >
                            <div class="grid min-w-0 gap-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Link
                                        :href="
                                            entry.current
                                                ? show([
                                                      property.id,
                                                      project.id,
                                                      quote.id,
                                                  ])
                                                : showVersion([
                                                      property.id,
                                                      project.id,
                                                      quote.id,
                                                      entry.id,
                                                  ])
                                        "
                                        :aria-current="
                                            entry.id === estimate?.id
                                                ? 'page'
                                                : undefined
                                        "
                                        class="rounded-sm font-medium underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none aria-[current=page]:underline"
                                        >Version {{ entry.version }}</Link
                                    >
                                    <Badge
                                        :variant="
                                            entry.current
                                                ? 'secondary'
                                                : 'outline'
                                        "
                                        >{{
                                            entry.current
                                                ? 'Current'
                                                : 'Earlier version'
                                        }}</Badge
                                    >
                                    <span
                                        v-if="entry.id === estimate?.id"
                                        class="text-sm text-muted-foreground"
                                        >(shown)</span
                                    >
                                </div>
                                <p class="text-sm text-muted-foreground">
                                    Received
                                    <time :datetime="entry.received_on">{{
                                        entry.received_on
                                    }}</time
                                    ><template v-if="entry.expires_on">
                                        · valid until
                                        <time :datetime="entry.expires_on">{{
                                            entry.expires_on
                                        }}</time></template
                                    ><template v-if="entry.recorded_at">
                                        · recorded
                                        {{
                                            formatTimestamp(entry.recorded_at)
                                        }}</template
                                    >
                                </p>
                            </div>
                            <p class="font-medium tabular-nums">
                                {{ entry.currency }} {{ entry.amount }}
                            </p>
                        </li>
                    </ol>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
