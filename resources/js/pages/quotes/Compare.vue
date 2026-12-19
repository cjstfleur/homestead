<script setup lang="ts">
import { Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
import { Pencil } from '@lucide/vue';
import AlertError from '@/components/AlertError.vue';
import ComparisonCriteria from '@/components/ComparisonCriteria.vue';
import ComparisonValuesDialog from '@/components/ComparisonValuesDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import {
    index as projectsIndex,
    show as projectShow,
} from '@/routes/properties/projects';
import { compare } from '@/routes/properties/projects/quotes';
import { show as showVersion } from '@/routes/properties/projects/quotes/versions';
import type { WorkspaceProperty } from '@/types';
import type {
    ComparisonColumn,
    ComparisonCriterion,
    ComparisonCriterionLimits,
    ComparisonOption,
    QuoteComparison,
    QuoteCoverageCost,
    QuoteOption,
} from '@/types/quote';

const props = defineProps<{
    property: WorkspaceProperty;
    project: { id: number; title: string; archived: boolean };
    options: ComparisonOption[];
    criteria: ComparisonCriterion[];
    criterionTypes: QuoteOption[];
    coverages: QuoteOption[];
    criterionLimits: ComparisonCriterionLimits;
    selected: number[];
    error: string | null;
    comparison: QuoteComparison | null;
}>();

type Row = {
    key: string;
    label: string;
    value: (column: ComparisonColumn) => string | null;
    long?: boolean;
};

const coverageRow = (cost: QuoteCoverageCost, label: string): Row => ({
    key: cost,
    label,
    value: (column) =>
        column.coverage.find((entry) => entry.cost === cost)?.value_label ??
        'Unknown',
});

/** The standard rows, in the order the homeowner reads an estimate. */
const rows: Row[] = [
    {
        key: 'estimated_duration',
        label: 'Duration',
        value: (column) => column.estimated_duration,
    },
    {
        key: 'estimated_start_on',
        label: 'Availability (estimated start)',
        value: (column) => column.estimated_start_on,
    },
    {
        key: 'expires_on',
        label: 'Valid until',
        value: (column) => column.expires_on,
    },
    {
        key: 'received_on',
        label: 'Received',
        value: (column) => column.received_on,
    },
    {
        key: 'warranty',
        label: 'Warranty',
        value: (column) => column.warranty,
        long: true,
    },
    {
        key: 'deposit_terms',
        label: 'Deposit',
        value: (column) => column.deposit_terms,
        long: true,
    },
    {
        key: 'payment_terms',
        label: 'Payment terms',
        value: (column) => column.payment_terms,
        long: true,
    },
    coverageRow('materials', 'Materials'),
    coverageRow('permits', 'Permits'),
    coverageRow('disposal', 'Disposal'),
    {
        key: 'scope',
        label: 'Scope',
        value: (column) => column.scope,
        long: true,
    },
    {
        key: 'exclusions',
        label: 'Exclusions',
        value: (column) => column.exclusions,
        long: true,
    },
    {
        key: 'notes',
        label: 'Notes',
        value: (column) => column.quote.notes,
        long: true,
    },
];

const chosen = ref<number[]>([...props.selected]);
const loading = ref(false);
const answersOpen = ref(false);
/** The version whose criteria answers are being edited, by id, so it follows reloaded props. */
const answeringId = ref<number | null>(null);
const answering = computed(
    () =>
        props.comparison?.columns.find(
            (column) => column.id === answeringId.value,
        ) ?? null,
);
let answersTrigger: HTMLElement | null = null;

watch(
    () => props.selected,
    (value) => {
        chosen.value = [...value];
    },
);

const versionCount = computed(() =>
    props.options.reduce((count, option) => count + option.versions.length, 0),
);
const currencyById = computed(
    () =>
        new Map(
            props.options.flatMap((option) =>
                option.versions.map((version) => [
                    version.id,
                    version.currency,
                ]),
            ),
        ),
);
const chosenCurrencies = computed(
    () =>
        new Set(
            chosen.value.map((id) => currencyById.value.get(id) ?? 'unknown'),
        ),
);
const lowest = computed(
    () => props.comparison?.columns.filter((column) => column.lowest) ?? [],
);

watchEffect(() => {
    const { property, project } = props;

    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(
            property,
            { title: 'Projects', href: projectsIndex(property.id) },
            {
                title: project.title,
                href: projectShow([property.id, project.id], {
                    query: { tab: 'quotes' },
                }),
            },
            {
                title: 'Compare versions',
                href: compare([property.id, project.id]),
            },
        ),
    });
});

function toggle(id: number, checked: boolean) {
    chosen.value = checked
        ? [...chosen.value, id]
        : chosen.value.filter((value) => value !== id);
}

function columnName(column: ComparisonColumn): string {
    return `${column.contractor}, version ${column.version}`;
}

function editAnswers(event: MouseEvent, column: ComparisonColumn) {
    answersTrigger = event.currentTarget as HTMLElement;
    answeringId.value = column.id;
    answersOpen.value = true;
}

function restoreAnswersFocus(event: Event) {
    event.preventDefault();
    const target = answersTrigger?.isConnected
        ? answersTrigger
        : document.getElementById('comparison-heading');

    target?.focus();
    answersTrigger = null;
}

function compareSelected() {
    router.visit(
        compare([props.property.id, props.project.id], {
            query: { versions: chosen.value },
        }),
        {
            preserveScroll: true,
            onStart: () => {
                loading.value = true;
            },
            onFinish: () => {
                loading.value = false;
            },
            onSuccess: () => {
                void nextTick(() =>
                    document
                        .getElementById(
                            props.error
                                ? 'comparison-error'
                                : 'comparison-heading',
                        )
                        ?.focus(),
                );
            },
            onHttpException: ({ status }) => {
                toast.error(
                    status === 403 || status === 404
                        ? 'This property or project is no longer available.'
                        : 'The comparison could not be loaded. Try again.',
                );

                return false;
            },
            onNetworkError: () => {
                toast.error(
                    'The comparison could not be loaded. Check your connection and try again.',
                );

                return false;
            },
        },
    );
}
</script>

<template>
    <div class="flex w-full max-w-6xl min-w-0 flex-1 flex-col gap-6 p-4">
        <Head :title="`Compare versions · ${project.title}`" />
        <div class="grid gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">
                Compare quote versions
            </h1>
            <p class="text-sm wrap-anywhere text-muted-foreground">
                {{ project.title }}
            </p>
        </div>

        <Card>
            <CardHeader>
                <CardTitle id="comparison-choice-title"
                    >Choose versions</CardTitle
                >
                <CardDescription
                    >Select two or more priced versions in one currency, current
                    or earlier. Quote requests without a price cannot be
                    compared.</CardDescription
                >
            </CardHeader>
            <CardContent>
                <div v-if="versionCount < 2" class="grid gap-3">
                    <p class="text-sm text-muted-foreground">
                        {{
                            versionCount === 0
                                ? 'No priced quote versions in this project yet.'
                                : 'Only one priced quote version is recorded in this project.'
                        }}
                        Record at least two priced estimates to compare them.
                    </p>
                    <Button as-child variant="outline" class="w-fit">
                        <Link
                            :href="
                                projectShow([property.id, project.id], {
                                    query: { tab: 'quotes' },
                                })
                            "
                            >Back to quotes</Link
                        >
                    </Button>
                </div>
                <form
                    v-else
                    class="grid gap-5"
                    aria-labelledby="comparison-choice-title"
                    :aria-busy="loading"
                    @submit.prevent="compareSelected"
                >
                    <div
                        v-if="error"
                        id="comparison-error"
                        tabindex="-1"
                        class="outline-none"
                    >
                        <AlertError
                            title="These versions cannot be compared."
                            :errors="[error]"
                        />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <fieldset
                            v-for="option in options"
                            :key="option.quote.id"
                            class="grid content-start gap-3 rounded-md border p-4"
                        >
                            <legend class="px-1 font-medium wrap-anywhere">
                                {{ option.quote.title }}
                            </legend>
                            <p
                                class="-mt-1 text-sm wrap-anywhere text-muted-foreground"
                            >
                                {{ option.quote.contractor }} ·
                                {{ option.quote.status_label }}
                            </p>
                            <div
                                v-for="version in option.versions"
                                :key="version.id"
                                class="flex items-start gap-3"
                            >
                                <Checkbox
                                    :id="`compare-version-${version.id}`"
                                    :model-value="chosen.includes(version.id)"
                                    @update:model-value="
                                        (checked) =>
                                            toggle(version.id, checked === true)
                                    "
                                />
                                <Label
                                    :for="`compare-version-${version.id}`"
                                    class="grid gap-0.5 font-normal"
                                >
                                    <span class="font-medium"
                                        >Version {{ version.version
                                        }}{{
                                            version.current
                                                ? ' (current)'
                                                : ' (earlier)'
                                        }}</span
                                    >
                                    <span
                                        class="text-muted-foreground tabular-nums"
                                        >{{ version.currency }}
                                        {{ version.amount }} · received
                                        {{ version.received_on }}</span
                                    >
                                </Label>
                            </div>
                        </fieldset>
                    </div>
                    <p
                        v-if="chosenCurrencies.size > 1"
                        class="text-sm text-muted-foreground"
                    >
                        The selected versions use more than one currency. Choose
                        versions in one currency; conversion is not supported.
                    </p>
                    <div class="flex flex-wrap items-center gap-3">
                        <Button
                            type="submit"
                            :disabled="loading || chosen.length < 2"
                        >
                            {{ loading ? 'Comparing…' : 'Compare selected' }}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="loading || chosen.length === 0"
                            @click="chosen = []"
                            >Clear selection</Button
                        >
                        <p
                            class="text-sm text-muted-foreground"
                            aria-live="polite"
                        >
                            {{ chosen.length }} selected
                        </p>
                    </div>
                    <p class="sr-only" role="status">
                        {{ loading ? 'Loading comparison…' : '' }}
                    </p>
                </form>
            </CardContent>
        </Card>

        <Card v-if="comparison" class="min-w-0">
            <CardHeader>
                <CardTitle id="comparison-heading" tabindex="-1"
                    >Side by side</CardTitle
                >
                <CardDescription>
                    Prices are shown as quoted, in {{ comparison.currency }}.
                    Exclusions and unknown costs are not added, and nothing is
                    recommended.
                    <template v-if="lowest.length === 1"
                        >The lowest quoted price is
                        {{ columnName(lowest[0]) }}.</template
                    >
                    <template v-else-if="lowest.length > 1"
                        >{{ lowest.length }} versions share the lowest quoted
                        price.</template
                    >
                </CardDescription>
            </CardHeader>
            <CardContent>
                <Table class="min-w-max" :aria-busy="loading">
                    <TableCaption class="sr-only"
                        >Comparison of {{ comparison.columns.length }} quote
                        versions in {{ comparison.currency }}. Columns are
                        versions; rows are the quoted terms, then this project's
                        criteria, which are your comparison notes rather than
                        quoted terms.</TableCaption
                    >
                    <TableHeader>
                        <TableRow>
                            <TableHead
                                scope="col"
                                class="w-28 bg-card whitespace-normal sm:sticky sm:left-0 sm:z-10 sm:w-40"
                                >Term</TableHead
                            >
                            <TableHead
                                v-for="column in comparison.columns"
                                :key="column.id"
                                scope="col"
                                class="h-auto max-w-72 min-w-44 py-3 align-top whitespace-normal sm:min-w-56"
                            >
                                <div class="grid gap-1">
                                    <span class="wrap-anywhere">{{
                                        column.contractor
                                    }}</span>
                                    <Link
                                        :href="
                                            showVersion([
                                                property.id,
                                                project.id,
                                                column.quote.id,
                                                column.id,
                                            ])
                                        "
                                        class="rounded-sm font-normal wrap-anywhere text-muted-foreground underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        >{{ column.quote.title }}</Link
                                    >
                                    <div class="flex flex-wrap gap-1">
                                        <Badge variant="secondary"
                                            >Version {{ column.version }}</Badge
                                        >
                                        <Badge
                                            :variant="
                                                column.current
                                                    ? 'secondary'
                                                    : 'outline'
                                            "
                                            >{{
                                                column.current
                                                    ? 'Current'
                                                    : 'Earlier version'
                                            }}</Badge
                                        >
                                        <Badge variant="outline">{{
                                            column.quote.status_label
                                        }}</Badge>
                                    </div>
                                </div>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow>
                            <TableHead
                                scope="row"
                                class="bg-card whitespace-normal sm:sticky sm:left-0 sm:z-10"
                                >Quoted amount</TableHead
                            >
                            <TableCell
                                v-for="column in comparison.columns"
                                :key="column.id"
                                class="align-top whitespace-normal"
                            >
                                <span class="font-semibold tabular-nums"
                                    >{{ column.currency }}
                                    {{ column.amount }}</span
                                >
                                <Badge
                                    v-if="column.lowest"
                                    variant="outline"
                                    class="mt-1 flex w-fit"
                                    >Lowest quoted price</Badge
                                >
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="row in rows" :key="row.key">
                            <TableHead
                                scope="row"
                                class="h-auto bg-card py-2 align-top whitespace-normal sm:sticky sm:left-0 sm:z-10"
                                >{{ row.label }}</TableHead
                            >
                            <TableCell
                                v-for="column in comparison.columns"
                                :key="column.id"
                                :class="[
                                    'max-w-72 align-top wrap-anywhere whitespace-normal',
                                    row.long ? 'whitespace-pre-wrap' : '',
                                    row.value(column) === null
                                        ? 'text-muted-foreground'
                                        : '',
                                ]"
                                >{{
                                    row.value(column) ?? 'Not stated'
                                }}</TableCell
                            >
                        </TableRow>
                    </TableBody>
                    <TableBody aria-label="Project criteria">
                        <TableRow class="bg-muted/50 hover:bg-muted/50">
                            <TableHead
                                scope="row"
                                class="h-auto bg-muted py-3 align-top whitespace-normal sm:sticky sm:left-0 sm:z-10"
                            >
                                <span class="grid gap-0.5"
                                    ><span>Project criteria</span
                                    ><span
                                        class="text-xs font-normal text-muted-foreground"
                                        >Your notes, not quoted terms</span
                                    ></span
                                >
                            </TableHead>
                            <TableCell
                                v-if="!criteria.length"
                                :colspan="comparison.columns.length"
                                class="align-top whitespace-normal text-muted-foreground"
                                >No criteria yet.
                                {{
                                    project.archived
                                        ? ''
                                        : 'Add them under Project criteria below.'
                                }}</TableCell
                            >
                            <template v-else>
                                <TableCell
                                    v-for="column in comparison.columns"
                                    :key="column.id"
                                    class="align-top whitespace-normal"
                                >
                                    <Button
                                        v-if="!project.archived"
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        :aria-label="`Edit criteria answers for ${columnName(column)}`"
                                        @click="editAnswers($event, column)"
                                    >
                                        <Pencil />
                                        Edit answers
                                    </Button>
                                </TableCell>
                            </template>
                        </TableRow>
                        <TableRow
                            v-for="(criterion, index) in criteria"
                            :key="criterion.id"
                        >
                            <TableHead
                                scope="row"
                                class="h-auto bg-card py-2 align-top wrap-anywhere whitespace-normal sm:sticky sm:left-0 sm:z-10"
                                >{{ criterion.label }}</TableHead
                            >
                            <TableCell
                                v-for="column in comparison.columns"
                                :key="column.id"
                                :class="[
                                    'max-w-72 align-top wrap-anywhere whitespace-pre-wrap',
                                    column.criteria[index]?.value === null
                                        ? 'text-muted-foreground'
                                        : '',
                                ]"
                                >{{
                                    column.criteria[index]?.label ?? 'Unknown'
                                }}</TableCell
                            >
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <ComparisonCriteria
            :property-id="property.id"
            :project-id="project.id"
            :archived="project.archived"
            :criteria="criteria"
            :types="criterionTypes"
            :limits="criterionLimits"
        />

        <ComparisonValuesDialog
            v-model:open="answersOpen"
            :property-id="property.id"
            :project-id="project.id"
            :column="answering"
            :criteria="criteria"
            :coverages="coverages"
            :text-max="criterionLimits.text"
            @close-auto-focus="restoreAnswersFocus"
        />
    </div>
</template>
