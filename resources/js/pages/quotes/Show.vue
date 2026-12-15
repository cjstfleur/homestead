<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import { computed, watchEffect } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import { show as contractorShow } from '@/routes/properties/contractors';
import {
    index as projectsIndex,
    show as projectShow,
} from '@/routes/properties/projects';
import { edit, show } from '@/routes/properties/projects/quotes';
import type { WorkspaceProperty } from '@/types';
import type { QuoteDetail } from '@/types/quote';

const props = defineProps<{
    property: WorkspaceProperty;
    project: { id: number; title: string; archived: boolean };
    quote: QuoteDetail;
}>();

const estimate = computed(() => props.quote.estimate);
const terms = computed(() =>
    estimate.value
        ? [
              { label: 'Deposit terms', value: estimate.value.deposit_terms },
              { label: 'Payment terms', value: estimate.value.payment_terms },
              { label: 'Warranty', value: estimate.value.warranty },
              { label: 'Scope', value: estimate.value.scope },
              { label: 'Exclusions', value: estimate.value.exclusions },
          ]
        : [],
);
const recordedAt = computed(() =>
    estimate.value?.recorded_at
        ? new Date(estimate.value.recorded_at).toLocaleString()
        : null,
);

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
        ),
    }),
);
</script>

<template>
    <div class="flex w-full max-w-4xl flex-1 flex-col gap-6 p-4">
        <Head :title="quote.title" />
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
            <Button v-if="!project.archived" variant="outline" as-child>
                <Link :href="edit([property.id, project.id, quote.id])">
                    <Pencil />
                    Edit quote
                </Link>
            </Button>
        </header>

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
                    <CardTitle>{{
                        estimate
                            ? `Estimate · version ${estimate.version}`
                            : 'Estimate'
                    }}</CardTitle>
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
                                    <template v-if="quote.expiry === 'expired'">
                                        (expired)</template
                                    >
                                    <template
                                        v-else-if="quote.expiry === 'expiring'"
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
                            Recorded {{ recordedAt }}. Recorded estimates cannot
                            be changed.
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
        </div>
    </div>
</template>
