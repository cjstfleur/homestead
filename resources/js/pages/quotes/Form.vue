<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { computed, nextTick, useTemplateRef, watch, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import { create as createContractor } from '@/routes/properties/contractors';
import {
    index as projectsIndex,
    show as projectShow,
} from '@/routes/properties/projects';
import {
    create,
    edit,
    show,
    store,
    update,
} from '@/routes/properties/projects/quotes';
import type { WorkspaceProperty } from '@/types';
import type { QuoteDetail, QuoteOption } from '@/types/quote';

const props = defineProps<{
    property: WorkspaceProperty;
    project: { id: number; title: string };
    defaultCurrency: string;
    quote: QuoteDetail | null;
    contractors: { id: number; name: string; archived: boolean }[];
    statuses: QuoteOption[];
    currencies: (QuoteOption & { digits: number })[];
    today: string;
}>();

const editor = useTemplateRef<HTMLFormElement>('editor');
const priced = computed(() => props.quote?.estimate != null);
const form = useForm({
    title: props.quote?.title ?? '',
    contractor_id: props.quote?.contractor.id.toString() ?? '',
    status: props.quote?.status ?? 'requested',
    requested_on: props.quote ? (props.quote.requested_on ?? '') : props.today,
    notes: props.quote?.notes ?? '',
    price_received: false,
    amount: '',
    currency: props.defaultCurrency,
    received_on: props.today,
    expires_on: '',
    estimated_duration: '',
    estimated_start_on: '',
    deposit_terms: '',
    payment_terms: '',
    warranty: '',
    scope: '',
    exclusions: '',
});

const priceStatuses = ['received', 'negotiating'];
const hasPrice = computed(() => priced.value || form.price_received);
const statusOptions = computed(() =>
    props.statuses.filter(({ value }) =>
        hasPrice.value ? value !== 'requested' : !priceStatuses.includes(value),
    ),
);
const heading = computed(() => {
    if (!props.quote) {
        return 'Request a quote';
    }

    return priced.value ? 'Edit quote' : 'Edit quote request';
});
const cancel = computed(() =>
    props.quote
        ? show([props.property.id, props.project.id, props.quote.id])
        : projectShow([props.property.id, props.project.id], {
              query: { tab: 'quotes' },
          }),
);
const amountExample = computed(() => {
    const digits =
        props.currencies.find(({ value }) => value === form.currency)?.digits ??
        2;

    return digits ? `8450.${'0'.repeat(digits)}` : '8450';
});
const termFields = [
    { key: 'deposit_terms', label: 'Deposit terms', max: 2000 },
    { key: 'payment_terms', label: 'Payment terms', max: 2000 },
    { key: 'warranty', label: 'Warranty', max: 2000 },
    { key: 'scope', label: 'Scope', max: 20000 },
    { key: 'exclusions', label: 'Exclusions', max: 20000 },
] as const;

watch(
    () => form.price_received,
    (received) => {
        if (received && form.status === 'requested') {
            form.status = 'received';
        } else if (!received && priceStatuses.includes(form.status)) {
            form.status = 'requested';
        }
    },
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
            ...(quote
                ? [
                      {
                          title: quote.title,
                          href: show([property.id, project.id, quote.id]),
                      },
                      {
                          title: 'Edit',
                          href: edit([property.id, project.id, quote.id]),
                      },
                  ]
                : [
                      {
                          title: 'Request a quote',
                          href: create([property.id, project.id]),
                      },
                  ]),
        ),
    });
});

function field(name: keyof typeof form.errors) {
    return {
        id: `quote-${name}`,
        'aria-invalid': !!form.errors[name],
        'aria-describedby': form.errors[name]
            ? `quote-${name}-error`
            : undefined,
    };
}

function save() {
    const action = props.quote
        ? update([props.property.id, props.project.id, props.quote.id])
        : store([props.property.id, props.project.id]);

    form.transform(
        ({
            title,
            contractor_id,
            status,
            requested_on,
            notes,
            ...estimate
        }) => ({
            title,
            contractor_id,
            status,
            requested_on,
            notes,
            ...(estimate.price_received ? estimate : { price_received: false }),
        }),
    ).submit(action, {
        onError: () => {
            void nextTick(() =>
                editor.value
                    ?.querySelector<HTMLElement>('[aria-invalid="true"]')
                    ?.focus(),
            );
        },
        onHttpException: ({ status }) => {
            toast.error(
                status === 403 || status === 404
                    ? 'This property, project or quote is no longer available.'
                    : 'The quote could not be saved. Try again.',
            );

            return false;
        },
        onNetworkError: () => {
            toast.error(
                'The quote could not be saved. Check your connection and try again.',
            );

            return false;
        },
    });
}
</script>

<template>
    <div class="flex w-full max-w-3xl flex-1 flex-col gap-6 p-4">
        <Head :title="heading" />
        <div class="grid gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">{{ heading }}</h1>
            <p class="text-sm wrap-anywhere text-muted-foreground">
                For {{ project.title }}
            </p>
        </div>
        <Card v-if="contractors.length === 0">
            <CardContent class="grid gap-3">
                <p class="text-sm">
                    Add a contractor to this property before you request a
                    quote.
                </p>
                <div class="flex flex-wrap gap-2">
                    <Button as-child
                        ><Link :href="createContractor(property.id)"
                            >Add contractor</Link
                        ></Button
                    >
                    <Button as-child variant="outline"
                        ><Link :href="cancel">Back to project</Link></Button
                    >
                </div>
            </CardContent>
        </Card>
        <Card v-else>
            <CardContent>
                <form
                    ref="editor"
                    class="grid gap-6"
                    :aria-busy="form.processing"
                    @submit.prevent="save"
                >
                    <fieldset class="grid gap-4">
                        <legend class="mb-2 font-semibold">Request</legend>
                        <div class="grid gap-2">
                            <Label for="quote-title">Title</Label>
                            <Input
                                v-bind="field('title')"
                                v-model="form.title"
                                required
                                maxlength="255"
                                placeholder="Bathroom tile and fixtures"
                            />
                            <InputError
                                id="quote-title-error"
                                role="alert"
                                :message="form.errors.title"
                            />
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="grid content-start gap-2">
                                <Label for="quote-contractor_id"
                                    >Contractor</Label
                                >
                                <Select
                                    v-model="form.contractor_id"
                                    :disabled="priced"
                                >
                                    <SelectTrigger
                                        v-bind="field('contractor_id')"
                                        class="w-full"
                                        ><SelectValue
                                            placeholder="Choose a contractor"
                                    /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="contractor in contractors"
                                            :key="contractor.id"
                                            :value="contractor.id.toString()"
                                        >
                                            {{ contractor.name
                                            }}{{
                                                contractor.archived
                                                    ? ' (archived)'
                                                    : ''
                                            }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <p
                                    v-if="priced"
                                    class="text-sm text-muted-foreground"
                                >
                                    The contractor is fixed once an estimate is
                                    recorded.
                                </p>
                                <InputError
                                    id="quote-contractor_id-error"
                                    role="alert"
                                    :message="form.errors.contractor_id"
                                />
                            </div>
                            <div class="grid content-start gap-2">
                                <Label for="quote-status">Status</Label>
                                <Select v-model="form.status">
                                    <SelectTrigger
                                        v-bind="field('status')"
                                        class="w-full"
                                        ><SelectValue
                                    /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="option in statusOptions"
                                            :key="option.value"
                                            :value="option.value"
                                        >
                                            {{ option.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    id="quote-status-error"
                                    role="alert"
                                    :message="form.errors.status"
                                />
                            </div>
                            <div class="grid content-start gap-2">
                                <Label for="quote-requested_on"
                                    >Request date (optional)</Label
                                >
                                <Input
                                    v-bind="field('requested_on')"
                                    v-model="form.requested_on"
                                    type="date"
                                />
                                <InputError
                                    id="quote-requested_on-error"
                                    role="alert"
                                    :message="form.errors.requested_on"
                                />
                            </div>
                        </div>
                        <div class="grid gap-2">
                            <Label for="quote-notes">Notes (optional)</Label>
                            <Textarea
                                v-bind="field('notes')"
                                v-model="form.notes"
                                rows="3"
                                maxlength="20000"
                            />
                            <InputError
                                id="quote-notes-error"
                                role="alert"
                                :message="form.errors.notes"
                            />
                        </div>
                    </fieldset>

                    <fieldset v-if="!priced" class="grid gap-4 border-t pt-6">
                        <legend class="sr-only">Estimate</legend>
                        <div class="flex items-start gap-3">
                            <Checkbox
                                id="quote-price_received"
                                v-model="form.price_received"
                                aria-describedby="quote-price_received-hint"
                            />
                            <div class="grid gap-1">
                                <Label for="quote-price_received"
                                    >Price received</Label
                                >
                                <p
                                    id="quote-price_received-hint"
                                    class="text-sm text-muted-foreground"
                                >
                                    Record a verbal or written estimate. It
                                    becomes version 1 and cannot be changed
                                    afterwards.
                                </p>
                            </div>
                        </div>
                        <template v-if="form.price_received">
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div class="grid content-start gap-2">
                                    <Label for="quote-amount"
                                        >Quoted amount</Label
                                    >
                                    <Input
                                        v-bind="field('amount')"
                                        v-model="form.amount"
                                        required
                                        inputmode="decimal"
                                        maxlength="16"
                                        :placeholder="amountExample"
                                    />
                                    <InputError
                                        id="quote-amount-error"
                                        role="alert"
                                        :message="form.errors.amount"
                                    />
                                </div>
                                <div class="grid content-start gap-2">
                                    <Label for="quote-currency">Currency</Label>
                                    <Select v-model="form.currency">
                                        <SelectTrigger
                                            v-bind="field('currency')"
                                            class="w-full"
                                            ><SelectValue
                                        /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem
                                                v-for="currency in currencies"
                                                :key="currency.value"
                                                :value="currency.value"
                                            >
                                                {{ currency.value }} ·
                                                {{ currency.label }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        id="quote-currency-error"
                                        role="alert"
                                        :message="form.errors.currency"
                                    />
                                </div>
                                <div class="grid content-start gap-2">
                                    <Label for="quote-received_on"
                                        >Received date</Label
                                    >
                                    <Input
                                        v-bind="field('received_on')"
                                        v-model="form.received_on"
                                        type="date"
                                        required
                                    />
                                    <InputError
                                        id="quote-received_on-error"
                                        role="alert"
                                        :message="form.errors.received_on"
                                    />
                                </div>
                                <div class="grid content-start gap-2">
                                    <Label for="quote-expires_on"
                                        >Valid until (optional)</Label
                                    >
                                    <Input
                                        v-bind="field('expires_on')"
                                        v-model="form.expires_on"
                                        type="date"
                                    />
                                    <InputError
                                        id="quote-expires_on-error"
                                        role="alert"
                                        :message="form.errors.expires_on"
                                    />
                                </div>
                                <div class="grid content-start gap-2">
                                    <Label for="quote-estimated_duration"
                                        >Estimated duration (optional)</Label
                                    >
                                    <Input
                                        v-bind="field('estimated_duration')"
                                        v-model="form.estimated_duration"
                                        maxlength="255"
                                        placeholder="3 weeks"
                                    />
                                    <InputError
                                        id="quote-estimated_duration-error"
                                        role="alert"
                                        :message="
                                            form.errors.estimated_duration
                                        "
                                    />
                                </div>
                                <div class="grid content-start gap-2">
                                    <Label for="quote-estimated_start_on"
                                        >Estimated start (optional)</Label
                                    >
                                    <Input
                                        v-bind="field('estimated_start_on')"
                                        v-model="form.estimated_start_on"
                                        type="date"
                                    />
                                    <InputError
                                        id="quote-estimated_start_on-error"
                                        role="alert"
                                        :message="
                                            form.errors.estimated_start_on
                                        "
                                    />
                                </div>
                            </div>
                            <div
                                v-for="term in termFields"
                                :key="term.key"
                                class="grid gap-2"
                            >
                                <Label :for="`quote-${term.key}`"
                                    >{{ term.label }} (optional)</Label
                                >
                                <Textarea
                                    v-bind="field(term.key)"
                                    v-model="form[term.key]"
                                    rows="3"
                                    :maxlength="term.max"
                                />
                                <InputError
                                    :id="`quote-${term.key}-error`"
                                    role="alert"
                                    :message="form.errors[term.key]"
                                />
                            </div>
                        </template>
                    </fieldset>
                    <p
                        v-else
                        class="border-t pt-6 text-sm text-muted-foreground"
                    >
                        Version {{ quote?.estimate?.version }} is recorded and
                        cannot be changed. Its price and terms are shown on the
                        quote.
                    </p>

                    <div class="flex flex-wrap gap-2">
                        <Button type="submit" :disabled="form.processing">
                            {{
                                form.processing
                                    ? 'Saving…'
                                    : form.price_received
                                      ? 'Save quote and estimate'
                                      : 'Save quote'
                            }}
                        </Button>
                        <Button as-child variant="outline"
                            ><Link :href="cancel">Cancel</Link></Button
                        >
                    </div>
                    <p class="sr-only" role="status">
                        {{ form.processing ? 'Saving quote…' : '' }}
                    </p>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
