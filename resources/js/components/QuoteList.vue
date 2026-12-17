<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Columns3, Plus } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import QuoteRow from '@/components/QuoteRow.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { compare, create } from '@/routes/properties/projects/quotes';
import type { QuoteFilterKey, QuoteListData, QuoteOption } from '@/types/quote';

const props = withDefaults(
    defineProps<{
        propertyId: number;
        list: QuoteListData;
        href: string;
        projectId?: number;
        canCreate?: boolean;
    }>(),
    { canCreate: false },
);

const filters = reactive({ ...props.list.filters });
const loading = ref(false);

watch(
    () => props.list.filters,
    (value) => Object.assign(filters, value),
);

const fields = computed<
    {
        key: Exclude<QuoteFilterKey, 'search'>;
        label: string;
        options: QuoteOption[];
    }[]
>(() => [
    {
        key: 'status',
        label: 'Status',
        options: [
            { value: 'all', label: 'All statuses' },
            ...props.list.statuses,
        ],
    },
    {
        key: 'contractor',
        label: 'Contractor',
        options: [
            { value: 'all', label: 'All contractors' },
            ...props.list.contractors,
        ],
    },
    ...(props.projectId === undefined
        ? [
              {
                  key: 'project' as const,
                  label: 'Project',
                  options: [
                      { value: 'all', label: 'All projects' },
                      ...props.list.projects,
                  ],
              },
          ]
        : []),
    {
        key: 'sort',
        label: 'Sort',
        options: [
            { value: 'newest', label: 'Newest first' },
            { value: 'oldest', label: 'Oldest first' },
            { value: 'title', label: 'Title A to Z' },
        ],
    },
]);

const isFiltered = computed(
    () =>
        props.list.filters.search !== '' ||
        fields.value.some(
            ({ key }) => key !== 'sort' && props.list.filters[key] !== 'all',
        ),
);

function loadQuotes(href: string, data?: typeof filters) {
    router.get(href, data, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            loading.value = true;
        },
        onFinish: () => {
            loading.value = false;
        },
        onHttpException: ({ status }) => {
            toast.error(
                status === 403 || status === 404
                    ? 'This property or project is no longer available.'
                    : 'The quotes could not be loaded. Try again.',
            );

            return false;
        },
        onNetworkError: () => {
            toast.error(
                'The quotes could not be loaded. Check your connection and try again.',
            );

            return false;
        },
    });
}
</script>

<template>
    <div class="grid gap-5">
        <div
            v-if="$slots.heading || projectId !== undefined"
            class="flex flex-wrap items-center justify-between gap-3"
        >
            <slot name="heading" />
            <div
                v-if="projectId !== undefined"
                class="ms-auto flex flex-wrap gap-2"
            >
                <Button as-child variant="outline">
                    <Link :href="compare([propertyId, projectId])">
                        <Columns3 />
                        Compare versions
                    </Link>
                </Button>
                <Button v-if="canCreate" as-child>
                    <Link :href="create([propertyId, projectId])">
                        <Plus />
                        Request quote
                    </Link>
                </Button>
            </div>
        </div>

        <form
            class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
            aria-label="Quote filters"
            @submit.prevent="loadQuotes(href, filters)"
        >
            <div class="grid min-w-0 gap-2">
                <Label for="quote-search">Search title or contractor</Label>
                <Input
                    id="quote-search"
                    v-model="filters.search"
                    type="search"
                    maxlength="255"
                />
            </div>
            <div
                v-for="field in fields"
                :key="field.key"
                class="grid min-w-0 gap-2"
            >
                <Label :for="`quote-filter-${field.key}`">{{
                    field.label
                }}</Label>
                <Select v-model="filters[field.key]">
                    <SelectTrigger
                        :id="`quote-filter-${field.key}`"
                        class="w-full min-w-0"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="option in field.options"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                <Button type="submit" variant="outline" :disabled="loading"
                    >Apply filters</Button
                >
                <Button
                    v-if="isFiltered"
                    type="button"
                    variant="ghost"
                    :disabled="loading"
                    @click="loadQuotes(href)"
                >
                    Clear filters
                </Button>
            </div>
        </form>

        <p class="sr-only" role="status">
            {{
                loading
                    ? 'Loading quotes…'
                    : `${list.quotes.total} quotes found`
            }}
        </p>
        <section aria-label="Quote results">
            <Card class="gap-0 py-0" :aria-busy="loading">
                <ul
                    v-if="list.quotes.data.length"
                    aria-label="Quotes"
                    class="divide-y"
                >
                    <li
                        v-for="quote in list.quotes.data"
                        :key="quote.id"
                        class="px-4 py-3"
                    >
                        <QuoteRow
                            :property-id="propertyId"
                            :quote="quote"
                            :show-project="projectId === undefined"
                        />
                    </li>
                </ul>
                <p v-else class="px-4 py-6 text-sm text-muted-foreground">
                    {{
                        isFiltered
                            ? 'No quotes match these filters.'
                            : 'No quotes here yet.'
                    }}
                </p>
            </Card>
        </section>
        <nav
            v-if="list.quotes.last_page > 1"
            aria-label="Quote pagination"
            class="flex flex-wrap items-center justify-between gap-2"
        >
            <Button
                type="button"
                variant="outline"
                :disabled="!list.quotes.prev_page_url || loading"
                @click="
                    list.quotes.prev_page_url &&
                    loadQuotes(list.quotes.prev_page_url)
                "
            >
                Previous
            </Button>
            <span class="text-sm text-muted-foreground"
                >Page {{ list.quotes.current_page }} of
                {{ list.quotes.last_page }}</span
            >
            <Button
                type="button"
                variant="outline"
                :disabled="!list.quotes.next_page_url || loading"
                @click="
                    list.quotes.next_page_url &&
                    loadQuotes(list.quotes.next_page_url)
                "
            >
                Next
            </Button>
        </nav>
    </div>
</template>
