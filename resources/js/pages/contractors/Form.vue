<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { computed, nextTick, useTemplateRef, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import {
    create,
    edit,
    index,
    show,
    store,
    update,
} from '@/routes/properties/contractors';
import type { WorkspaceProperty } from '@/types';
import type { ContractorDetail } from '@/types/contractor';

const props = defineProps<{
    property: WorkspaceProperty;
    contractor: ContractorDetail | null;
}>();

const editor = useTemplateRef<HTMLFormElement>('editor');
const contractor = props.contractor;
const form = useForm({
    business_name: contractor?.business_name ?? '',
    contact_name: contractor?.contact_name ?? '',
    phone: contractor?.phone ?? '',
    email: contractor?.email ?? '',
    website: contractor?.website ?? '',
    trade: contractor?.trade ?? '',
    notes: contractor?.notes ?? '',
    rating: contractor?.rating?.toString() ?? '',
    license_details: contractor?.license_details ?? '',
    license_verified_on: contractor?.license_verified_on ?? '',
    insurance_details: contractor?.insurance_details ?? '',
    insurance_verified_on: contractor?.insurance_verified_on ?? '',
});

type Field = {
    name: keyof typeof form.errors;
    label: string;
    type?: string;
    required?: boolean;
    maxlength?: number;
    multiline?: boolean;
    min?: number;
    max?: number;
};

const sections: { label: string; fields: Field[] }[] = [
    {
        label: 'Business and contact',
        fields: [
            {
                name: 'business_name',
                label: 'Business name',
                required: true,
                maxlength: 255,
            },
            { name: 'trade', label: 'Trade', maxlength: 255 },
            { name: 'contact_name', label: 'Contact person', maxlength: 255 },
            { name: 'phone', label: 'Phone', type: 'tel', maxlength: 50 },
            { name: 'email', label: 'Email', type: 'email', maxlength: 255 },
            { name: 'website', label: 'Website', type: 'url', maxlength: 2048 },
        ],
    },
    {
        label: 'Personal notes',
        fields: [
            {
                name: 'rating',
                label: 'Personal rating (1 to 5)',
                type: 'number',
                min: 1,
                max: 5,
            },
            {
                name: 'notes',
                label: 'Notes',
                multiline: true,
                maxlength: 10000,
            },
        ],
    },
    {
        label: 'Homeowner verification records',
        fields: [
            {
                name: 'license_details',
                label: 'License details',
                multiline: true,
                maxlength: 2000,
            },
            {
                name: 'license_verified_on',
                label: 'License verification date',
                type: 'date',
            },
            {
                name: 'insurance_details',
                label: 'Insurance details',
                multiline: true,
                maxlength: 2000,
            },
            {
                name: 'insurance_verified_on',
                label: 'Insurance verification date',
                type: 'date',
            },
        ],
    },
];

const heading = computed(() =>
    props.contractor ? 'Edit contractor' : 'New contractor',
);
const cancel = computed(() =>
    props.contractor
        ? show([props.property.id, props.contractor.id])
        : index(props.property.id),
);

watchEffect(() => {
    const { property, contractor } = props;

    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(
            property,
            { title: 'Contractors', href: index(property.id) },
            ...(contractor
                ? [
                      {
                          title: contractor.business_name,
                          href: show([property.id, contractor.id]),
                      },
                      {
                          title: 'Edit',
                          href: edit([property.id, contractor.id]),
                      },
                  ]
                : [{ title: 'New contractor', href: create(property.id) }]),
        ),
    });
});

function inputAttributes(name: Field['name']) {
    return {
        id: `contractor-${name}`,
        'aria-invalid': !!form.errors[name],
        'aria-describedby': form.errors[name]
            ? `contractor-${name}-error`
            : undefined,
    };
}

function save() {
    const action = props.contractor
        ? update([props.property.id, props.contractor.id])
        : store(props.property.id);

    form.submit(action, {
        onFinish: () => {
            if (!form.hasErrors) {
                return;
            }

            void nextTick(() =>
                editor.value
                    ?.querySelector<HTMLElement>('[aria-invalid="true"]')
                    ?.focus(),
            );
        },
        onHttpException: ({ status }) => {
            toast.error(
                status === 403 || status === 404
                    ? 'This property or contractor is no longer available.'
                    : 'The contractor could not be saved. Try again.',
            );

            return false;
        },
        onNetworkError: () => {
            toast.error(
                'The contractor could not be saved. Check your connection and try again.',
            );

            return false;
        },
    });
}
</script>

<template>
    <div class="flex w-full max-w-3xl flex-1 flex-col gap-6 p-4">
        <Head :title="heading" />
        <header class="grid gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">{{ heading }}</h1>
            <p class="text-sm text-muted-foreground">
                Only the business name is required.
            </p>
        </header>
        <form
            ref="editor"
            class="grid gap-4"
            :aria-busy="form.processing"
            @submit.prevent="save"
        >
            <Card v-for="section in sections" :key="section.label">
                <CardContent>
                    <fieldset
                        class="grid min-w-0 gap-4 sm:grid-cols-2"
                        :disabled="form.processing"
                    >
                        <legend class="mb-4 text-base font-semibold">
                            {{ section.label }}
                        </legend>
                        <div
                            v-for="field in section.fields"
                            :key="field.name"
                            class="grid min-w-0 content-start gap-2"
                            :class="{ 'sm:col-span-2': field.name === 'notes' }"
                        >
                            <Label :for="`contractor-${field.name}`">{{
                                field.label
                            }}</Label>
                            <component
                                :is="field.multiline ? Textarea : Input"
                                v-bind="inputAttributes(field.name)"
                                :model-value="form[field.name]"
                                :rows="field.multiline ? 3 : undefined"
                                :type="field.type"
                                :required="field.required"
                                :maxlength="field.maxlength"
                                :min="field.min"
                                :max="field.max"
                                @update:model-value="
                                    form[field.name] = String($event)
                                "
                            />
                            <InputError
                                :id="`contractor-${field.name}-error`"
                                role="alert"
                                :message="form.errors[field.name]"
                            />
                        </div>
                    </fieldset>
                </CardContent>
            </Card>
            <div class="flex flex-wrap gap-2">
                <Button type="submit" :disabled="form.processing">
                    {{ form.processing ? 'Saving…' : 'Save contractor' }}
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="cancel">Cancel</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
