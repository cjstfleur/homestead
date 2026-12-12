<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { House, Plus } from '@lucide/vue';
import PropertyController from '@/actions/App/Http/Controllers/PropertyController';
import Heading from '@/components/Heading.vue';
import PropertyFormDialog from '@/components/PropertyFormDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { index } from '@/routes/properties';
import type { CurrencyOption, Property } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Properties',
                href: index(),
            },
        ],
    },
});

defineProps<{
    properties: Property[];
    timezones: string[];
    currencies: CurrencyOption[];
}>();
</script>

<template>
    <Head title="Properties" />

    <div class="flex flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Properties"
                description="The homes you manage or help to manage"
            />
            <PropertyFormDialog
                v-if="properties.length > 0"
                :timezones="timezones"
                :currencies="currencies"
            >
                <Button>
                    <Plus />
                    New property
                </Button>
            </PropertyFormDialog>
        </div>

        <Card v-if="properties.length === 0" class="mx-auto w-full max-w-md">
            <CardHeader class="items-center text-center">
                <div
                    class="mx-auto mb-2 flex size-10 items-center justify-center rounded-full bg-muted"
                >
                    <House class="size-5" aria-hidden="true" />
                </div>
                <CardTitle>Add your first property</CardTitle>
                <CardDescription>
                    A property holds your rooms, projects and quotes. You can
                    add more properties later.
                </CardDescription>
            </CardHeader>
            <CardContent class="flex justify-center">
                <PropertyFormDialog
                    :timezones="timezones"
                    :currencies="currencies"
                >
                    <Button>
                        <Plus />
                        Add property
                    </Button>
                </PropertyFormDialog>
            </CardContent>
        </Card>

        <ul v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="property in properties" :key="property.id">
                <Link
                    :href="PropertyController.show(property.id)"
                    class="block h-full rounded-xl focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    <Card
                        class="h-full transition-colors hover:bg-accent/50"
                        :class="{ 'opacity-70': property.archived_at }"
                    >
                        <CardHeader>
                            <CardTitle>{{ property.name }}</CardTitle>
                            <CardDescription>
                                {{ property.address ?? 'No address' }}
                            </CardDescription>
                        </CardHeader>
                        <CardContent class="flex flex-wrap gap-2">
                            <Badge variant="secondary" class="capitalize">
                                {{ property.role }}
                            </Badge>
                            <Badge variant="outline">
                                {{ property.currency }}
                            </Badge>
                            <Badge
                                v-if="property.archived_at"
                                variant="outline"
                            >
                                Archived
                            </Badge>
                        </CardContent>
                    </Card>
                </Link>
            </li>
        </ul>
    </div>
</template>
