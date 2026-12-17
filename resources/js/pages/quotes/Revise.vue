<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { computed, nextTick, useTemplateRef, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
import AlertError from '@/components/AlertError.vue';
import QuoteEstimateFields from '@/components/QuoteEstimateFields.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import {
    index as projectsIndex,
    show as projectShow,
} from '@/routes/properties/projects';
import { show } from '@/routes/properties/projects/quotes';
import { create, store } from '@/routes/properties/projects/quotes/versions';
import type { WorkspaceProperty } from '@/types';
import type {
    QuoteDetail,
    QuoteEstimateFields as QuoteEstimateFieldValues,
    QuoteOption,
} from '@/types/quote';

const props = defineProps<{
    property: WorkspaceProperty;
    project: { id: number; title: string };
    quote: QuoteDetail & { estimate: NonNullable<QuoteDetail['estimate']> };
    currencies: (QuoteOption & { digits: number })[];
    coverages: QuoteOption[];
    today: string;
}>();

const editor = useTemplateRef<HTMLFormElement>('editor');
const base = props.quote.estimate;
const nextVersion = computed(() => base.version + 1);

// Start from the current version so only what the contractor changed needs editing.
// The received and expiry dates belong to the new revision, so they start fresh.
function coverageValues(): Pick<
    QuoteEstimateFieldValues,
    'materials' | 'permits' | 'disposal'
> {
    const value = (cost: string) =>
        base.coverage.find((entry) => entry.cost === cost)?.value ?? 'unknown';

    return {
        materials: value('materials'),
        permits: value('permits'),
        disposal: value('disposal'),
    };
}

const form = useForm({
    base_version: base.version,
    amount: base.amount,
    currency: base.currency,
    received_on:
        props.today < base.received_on ? base.received_on : props.today,
    expires_on: '',
    estimated_duration: base.estimated_duration ?? '',
    estimated_start_on: base.estimated_start_on ?? '',
    deposit_terms: base.deposit_terms ?? '',
    payment_terms: base.payment_terms ?? '',
    warranty: base.warranty ?? '',
    scope: base.scope ?? '',
    exclusions: base.exclusions ?? '',
    ...coverageValues(),
    // A calculated line amount starts blank so it follows quantity and unit cost edits.
    lines: base.items.map((item) => ({
        description: item.description ?? '',
        quantity: item.quantity ?? '',
        unit_cost: item.unit_cost ?? '',
        amount: item.amount_calculated ? '' : (item.amount ?? ''),
    })),
});
const quoteUrl = computed(() =>
    show([props.property.id, props.project.id, props.quote.id]),
);

watchEffect(() => {
    const { property, project, quote } = props;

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
            { title: quote.title, href: quoteUrl.value },
            {
                title: 'Revise estimate',
                href: create([property.id, project.id, quote.id]),
            },
        ),
    });
});

function save() {
    form.submit(store([props.property.id, props.project.id, props.quote.id]), {
        onError: (errors) => {
            void nextTick(() => {
                const invalid = editor.value?.querySelector<HTMLElement>(
                    '[aria-invalid="true"]',
                );

                if (invalid && !errors.base_version) {
                    invalid.focus();
                } else {
                    editor.value
                        ?.querySelector<HTMLElement>('#quote-revision-error')
                        ?.focus();
                }
            });
        },
        onHttpException: ({ status }) => {
            toast.error(
                status === 403 || status === 404
                    ? 'This property, project or quote is no longer available.'
                    : 'The revision could not be saved. Try again.',
            );

            return false;
        },
        onNetworkError: () => {
            toast.error(
                'The revision could not be saved. Check your connection and try again.',
            );

            return false;
        },
    });
}
</script>

<template>
    <div class="flex w-full max-w-3xl flex-1 flex-col gap-6 p-4">
        <Head :title="`Revise estimate · ${quote.title}`" />
        <div class="grid gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">
                Revise estimate
            </h1>
            <p class="text-sm wrap-anywhere text-muted-foreground">
                {{ quote.title }} · {{ quote.contractor.name }}
            </p>
        </div>
        <Card>
            <CardContent>
                <form
                    ref="editor"
                    class="grid gap-6"
                    :aria-busy="form.processing"
                    @submit.prevent="save"
                >
                    <div
                        v-if="form.errors.base_version"
                        id="quote-revision-error"
                        tabindex="-1"
                        class="outline-none"
                    >
                        <AlertError
                            title="The revision was not recorded."
                            :errors="[form.errors.base_version]"
                        />
                    </div>
                    <p class="text-sm text-muted-foreground">
                        This records version {{ nextVersion }} and makes it the
                        current estimate. Version {{ base.version }} and its
                        line items stay unchanged in the quote history. The
                        fields start from version {{ base.version }}: change
                        what the contractor revised.
                    </p>
                    <fieldset class="grid gap-4">
                        <legend class="mb-2 font-semibold">
                            Version {{ nextVersion }}
                        </legend>
                        <QuoteEstimateFields
                            :form="form"
                            :currencies="currencies"
                            :coverages="coverages"
                        />
                    </fieldset>

                    <div class="flex flex-wrap gap-2">
                        <Button type="submit" :disabled="form.processing">
                            {{
                                form.processing
                                    ? 'Saving…'
                                    : `Record version ${nextVersion}`
                            }}
                        </Button>
                        <Button as-child variant="outline"
                            ><Link :href="quoteUrl">Cancel</Link></Button
                        >
                    </div>
                    <p class="sr-only" role="status">
                        {{ form.processing ? 'Saving revision…' : '' }}
                    </p>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
