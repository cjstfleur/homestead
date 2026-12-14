<script setup lang="ts">
import { Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { reactive, ref, watch, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
import { Badge } from '@/components/ui/badge';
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
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import { index as propertiesIndex } from '@/routes/properties';
import { create, index, show } from '@/routes/properties/contractors';
import type { WorkspaceProperty } from '@/types';
import type { ContractorSummary } from '@/types/contractor';

const props = defineProps<{
    property: WorkspaceProperty;
    contractors: {
        data: ContractorSummary[];
        total: number;
        current_page: number;
        last_page: number;
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    filters: { search: string; status: string; sort: string };
}>();

const filters = reactive({ ...props.filters });
const loading = ref(false);

watch(
    () => props.filters,
    (value) => Object.assign(filters, value),
);
watchEffect(() =>
    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(props.property, {
            title: 'Contractors',
            href: index(props.property.id),
        }),
    }),
);

function loadContractors(url: string, data?: typeof props.filters) {
    router.get(url, data, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
        onHttpException: ({ status }) => {
            if (status === 403 || status === 404) {
                toast.error('This property is no longer available.');
                router.visit(propertiesIndex());
            } else {
                toast.error('Contractors could not be loaded. Try again.');
            }

            return false;
        },
        onNetworkError: () => {
            toast.error(
                'Contractors could not be loaded. Check your connection and try again.',
            );

            return false;
        },
    });
}
</script>

<template>
    <div class="flex w-full max-w-5xl flex-1 flex-col gap-6 p-4">
        <Head :title="`Contractors · ${property.name}`" />
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold tracking-tight">Contractors</h1>
            <Button as-child>
                <Link :href="create(property.id)">
                    <Plus />
                    New contractor
                </Link>
            </Button>
        </div>

        <form
            class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_9rem_10rem_auto] lg:items-end"
            @submit.prevent="loadContractors(index.url(property.id), filters)"
        >
            <div class="grid gap-2">
                <Label for="contractor-search"
                    >Search by business, contact, or trade</Label
                >
                <Input
                    id="contractor-search"
                    v-model="filters.search"
                    type="search"
                    maxlength="255"
                />
            </div>
            <div class="grid gap-2">
                <Label for="contractor-status-filter">Visibility</Label>
                <Select v-model="filters.status">
                    <SelectTrigger id="contractor-status-filter" class="w-full"
                        ><SelectValue
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="active">Active</SelectItem>
                        <SelectItem value="archived">Archived</SelectItem>
                        <SelectItem value="all">All contractors</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid gap-2">
                <Label for="contractor-sort">Sort by business name</Label>
                <Select v-model="filters.sort">
                    <SelectTrigger id="contractor-sort" class="w-full"
                        ><SelectValue
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="asc">A to Z</SelectItem>
                        <SelectItem value="desc">Z to A</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <Button
                type="submit"
                variant="outline"
                class="justify-self-start"
                :disabled="loading"
            >
                Apply
            </Button>
        </form>

        <p class="sr-only" role="status">
            {{
                loading
                    ? 'Loading contractors…'
                    : `${contractors.total} ${contractors.total === 1 ? 'contractor' : 'contractors'} found.`
            }}
        </p>
        <Card class="gap-0 py-0" :aria-busy="loading">
            <ul
                v-if="contractors.data.length"
                aria-label="Contractors"
                class="divide-y"
            >
                <li
                    v-for="contractor in contractors.data"
                    :key="contractor.id"
                    class="grid gap-2 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center sm:gap-4"
                >
                    <div class="min-w-0">
                        <Link
                            :href="show([property.id, contractor.id])"
                            class="rounded-sm font-medium wrap-anywhere underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            {{ contractor.business_name }}
                        </Link>
                        <p
                            v-if="contractor.trade || contractor.contact_name"
                            class="text-sm wrap-anywhere text-muted-foreground"
                        >
                            {{
                                [contractor.trade, contractor.contact_name]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </p>
                    </div>
                    <Badge v-if="contractor.archived_at" variant="outline"
                        >Archived</Badge
                    >
                </li>
            </ul>
            <p v-else class="px-4 py-6 text-sm text-muted-foreground">
                {{
                    props.filters.search
                        ? 'No contractors match these filters.'
                        : props.filters.status === 'archived'
                          ? 'No archived contractors yet.'
                          : props.filters.status === 'all'
                            ? 'No contractors yet.'
                            : 'No active contractors. Add one or view archived contractors.'
                }}
            </p>
        </Card>
        <nav
            v-if="contractors.last_page > 1 || contractors.prev_page_url"
            aria-label="Contractor pagination"
            class="flex flex-wrap items-center justify-between gap-2"
        >
            <Button
                variant="outline"
                :disabled="!contractors.prev_page_url || loading"
                @click="
                    contractors.prev_page_url &&
                    loadContractors(contractors.prev_page_url)
                "
            >
                Previous
            </Button>
            <span class="text-sm text-muted-foreground"
                >Page {{ contractors.current_page }} of
                {{ contractors.last_page }}</span
            >
            <Button
                variant="outline"
                :disabled="!contractors.next_page_url || loading"
                @click="
                    contractors.next_page_url &&
                    loadContractors(contractors.next_page_url)
                "
            >
                Next
            </Button>
        </nav>
    </div>
</template>
