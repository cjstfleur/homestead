<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import {
    Archive,
    ArchiveRestore,
    BriefcaseBusiness,
    DoorOpen,
    Pencil,
    Users,
} from '@lucide/vue';
import { computed, watchEffect } from 'vue';
import PropertyController from '@/actions/App/Http/Controllers/PropertyController';
import PropertyMemberController from '@/actions/App/Http/Controllers/PropertyMemberController';
import Heading from '@/components/Heading.vue';
import PropertyFormDialog from '@/components/PropertyFormDialog.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import { index as contractorsIndex } from '@/routes/properties/contractors';
import { index as roomsIndex } from '@/routes/properties/rooms';
import type { CurrencyOption, Property } from '@/types';

const props = defineProps<{
    property: Property;
    timezones: string[];
    currencies: CurrencyOption[];
}>();

const isOwner = computed(() => props.property.role === 'owner');

const currencyLabel = computed(
    () =>
        props.currencies.find(
            (currency) => currency.value === props.property.currency,
        )?.label,
);

watchEffect(() => {
    setLayoutProps({ breadcrumbs: propertyBreadcrumbs(props.property) });
});
</script>

<template>
    <Head :title="property.name" />

    <div class="flex max-w-3xl flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-2">
                <Heading :title="property.name" class="mb-0!" />
                <div class="flex flex-wrap gap-2">
                    <Badge variant="secondary" class="capitalize">
                        {{ property.role }}
                    </Badge>
                    <Badge v-if="property.archived_at" variant="outline">
                        Archived
                    </Badge>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <Link :href="roomsIndex(property.id)">
                        <DoorOpen />
                        Rooms
                    </Link>
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="contractorsIndex(property.id)">
                        <BriefcaseBusiness />
                        Contractors
                    </Link>
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="PropertyMemberController.index(property.id)">
                        <Users />
                        Members
                    </Link>
                </Button>
                <PropertyFormDialog
                    v-if="isOwner"
                    :property="property"
                    :timezones="timezones"
                    :currencies="currencies"
                >
                    <Button variant="outline">
                        <Pencil />
                        Edit
                    </Button>
                </PropertyFormDialog>
                <Button
                    v-if="isOwner && property.archived_at"
                    variant="outline"
                    as-child
                >
                    <Link
                        :href="PropertyController.restore(property.id)"
                        as="button"
                        preserve-scroll
                    >
                        <ArchiveRestore />
                        Restore
                    </Link>
                </Button>
                <Button v-else-if="isOwner" variant="outline" as-child>
                    <Link
                        :href="PropertyController.archive(property.id)"
                        as="button"
                        preserve-scroll
                    >
                        <Archive />
                        Archive
                    </Link>
                </Button>
            </div>
        </div>

        <Alert v-if="property.archived_at">
            <Archive />
            <AlertTitle>This property is archived</AlertTitle>
            <AlertDescription>
                Its records are kept and stay available to its members.
            </AlertDescription>
        </Alert>

        <Card>
            <CardContent>
                <dl class="grid gap-4 sm:grid-cols-3">
                    <div class="space-y-1">
                        <dt class="text-sm text-muted-foreground">Address</dt>
                        <dd>{{ property.address ?? 'No address' }}</dd>
                    </div>
                    <div class="space-y-1">
                        <dt class="text-sm text-muted-foreground">Timezone</dt>
                        <dd>{{ property.timezone }}</dd>
                    </div>
                    <div class="space-y-1">
                        <dt class="text-sm text-muted-foreground">Currency</dt>
                        <dd>
                            {{ property.currency }}
                            <span
                                v-if="currencyLabel"
                                class="text-muted-foreground"
                            >
                                · {{ currencyLabel }}
                            </span>
                        </dd>
                    </div>
                </dl>
            </CardContent>
        </Card>

        <p v-if="!isOwner" class="text-sm text-muted-foreground">
            Only owners can change the settings and members of this property.
        </p>
    </div>
</template>
