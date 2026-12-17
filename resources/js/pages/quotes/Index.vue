<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, watchEffect } from 'vue';
import QuoteList from '@/components/QuoteList.vue';
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import { index } from '@/routes/properties/quotes';
import type { WorkspaceProperty } from '@/types';
import type { QuoteListData } from '@/types/quote';

const props = defineProps<{
    property: WorkspaceProperty;
    quoteList: QuoteListData;
}>();

const heading = computed(() =>
    props.quoteList.filters.status === 'requested'
        ? 'Outstanding quote requests'
        : 'Quotes',
);

watchEffect(() =>
    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(props.property, {
            title: 'Quotes',
            href: index(props.property.id),
        }),
    }),
);
</script>

<template>
    <div class="flex w-full max-w-4xl flex-1 flex-col gap-6 p-4">
        <Head :title="heading" />
        <QuoteList
            :property-id="property.id"
            :list="quoteList"
            :href="index.url(property.id)"
        >
            <template #heading>
                <div class="grid gap-1">
                    <h1 class="text-2xl font-semibold tracking-tight">
                        {{ heading }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Quotes from every project at this property. Request a
                        new quote from its project.
                    </p>
                </div>
            </template>
        </QuoteList>
    </div>
</template>
