<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import QuoteLineItems from '@/components/QuoteLineItems.vue';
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
import type { QuoteEstimateFields, QuoteOption } from '@/types/quote';

/** The price, dates, terms and line items of one quote version, bound to a parent form. */
const props = defineProps<{
    form: QuoteEstimateFields & {
        errors: Partial<Record<string, string>>;
        clearErrors(...fields: string[]): unknown;
    };
    currencies: (QuoteOption & { digits: number })[];
    coverages: QuoteOption[];
}>();

const digits = computed(
    () =>
        props.currencies.find(({ value }) => value === props.form.currency)
            ?.digits ?? 2,
);
const amountExample = computed(() =>
    digits.value ? `8450.${'0'.repeat(digits.value)}` : '8450',
);
const coverageFields = [
    { key: 'materials', label: 'Materials' },
    { key: 'permits', label: 'Permits' },
    { key: 'disposal', label: 'Disposal' },
] as const;
const termFields = [
    { key: 'deposit_terms', label: 'Deposit terms', max: 2000 },
    { key: 'payment_terms', label: 'Payment terms', max: 2000 },
    { key: 'warranty', label: 'Warranty', max: 2000 },
    { key: 'scope', label: 'Scope', max: 20000 },
    { key: 'exclusions', label: 'Exclusions', max: 20000 },
] as const;

function field(name: Exclude<keyof QuoteEstimateFields, 'lines'>) {
    return {
        id: `quote-${name}`,
        'aria-invalid': !!props.form.errors[name],
        'aria-describedby': props.form.errors[name]
            ? `quote-${name}-error`
            : undefined,
    };
}
</script>

<template>
    <div class="grid gap-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="grid content-start gap-2">
                <Label for="quote-amount">Quoted amount</Label>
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
                    <SelectTrigger v-bind="field('currency')" class="w-full"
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
                <Label for="quote-received_on">Received date</Label>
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
                <Label for="quote-expires_on">Valid until (optional)</Label>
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
                    :message="form.errors.estimated_duration"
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
                    :message="form.errors.estimated_start_on"
                />
            </div>
        </div>
        <fieldset class="grid gap-2">
            <legend class="text-sm font-medium">
                Covered by this estimate
            </legend>
            <p id="quote-coverage-hint" class="text-sm text-muted-foreground">
                Leave Unknown when the estimate does not say. Unknown is never
                treated as included.
            </p>
            <div class="grid grid-cols-1 gap-4 pt-2 sm:grid-cols-3">
                <div
                    v-for="cost in coverageFields"
                    :key="cost.key"
                    class="grid content-start gap-2"
                >
                    <Label :for="`quote-${cost.key}`">{{ cost.label }}</Label>
                    <Select v-model="form[cost.key]">
                        <SelectTrigger
                            v-bind="field(cost.key)"
                            class="w-full"
                            :aria-describedby="
                                form.errors[cost.key]
                                    ? `quote-${cost.key}-error`
                                    : 'quote-coverage-hint'
                            "
                            ><SelectValue
                        /></SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="option in coverages"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError
                        :id="`quote-${cost.key}-error`"
                        role="alert"
                        :message="form.errors[cost.key]"
                    />
                </div>
            </div>
        </fieldset>
        <QuoteLineItems :form="form" :digits="digits" />
        <div v-for="term in termFields" :key="term.key" class="grid gap-2">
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
    </div>
</template>
