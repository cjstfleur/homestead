<script setup lang="ts">
import { Plus, Trash2, TriangleAlert } from '@lucide/vue';
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatMinorUnits, lineAmount, summarizeLines } from '@/lib/quoteLines';
import type { QuoteLineInput } from '@/types/quote';

/**
 * Optional itemized lines of one quote version. The quoted amount stays the
 * recorded total; this section only explains how the lines compare with it.
 */
const props = defineProps<{
    form: {
        amount: string;
        currency: string;
        lines: QuoteLineInput[];
        errors: Partial<Record<string, string>>;
        clearErrors(...fields: string[]): unknown;
    };
    digits: number;
}>();

const section = useTemplateRef<HTMLElement>('section');
let nextKey = props.form.lines.length;
const keys = ref(props.form.lines.map((_, index) => index));
const fields = [
    { key: 'quantity', label: 'Quantity', inputmode: 'decimal', max: 13 },
    { key: 'unit_cost', label: 'Unit cost', inputmode: 'decimal', max: 16 },
] as const;

const summary = computed(() =>
    summarizeLines(props.form.lines, props.form.amount, props.digits),
);
const difference = computed(() => {
    const { sum, total } = summary.value ?? {};

    return sum == null || total == null || sum === total
        ? null
        : { minor: sum > total ? sum - total : total - sum, over: sum > total };
});

const matchMessage = computed(() => {
    const { sum, total, linesWithoutAmount } = summary.value ?? {};

    if (sum == null) {
        return null;
    }

    const missing = linesWithoutAmount
        ? ` ${linesWithoutAmount === 1 ? '1 line has' : `${linesWithoutAmount} lines have`} no amount.`
        : '';

    return `Line items add up to ${money(sum)}${total == null ? '' : ', matching the quoted amount'}.${missing}`;
});

function money(minor: bigint): string {
    return `${props.form.currency} ${formatMinorUnits(minor, props.digits)}`;
}

function calculated(line: QuoteLineInput): string | null {
    const { minor, calculated } = lineAmount(line, props.digits);

    return calculated && minor !== null ? money(minor) : null;
}

function id(index: number, name: keyof QuoteLineInput | 'calculated'): string {
    return `quote-lines-${index}-${name}`;
}

function error(index: number, name: keyof QuoteLineInput): string | undefined {
    return props.form.errors[`lines.${index}.${name}`];
}

function described(index: number, name: keyof QuoteLineInput) {
    const ids = [
        error(index, name) ? `${id(index, name)}-error` : null,
        name === 'amount' && calculated(props.form.lines[index])
            ? id(index, 'calculated')
            : null,
    ].filter(Boolean);

    return {
        id: id(index, name),
        'aria-invalid': !!error(index, name),
        'aria-describedby': ids.length ? ids.join(' ') : undefined,
    };
}

function focus(selector: string) {
    void nextTick(() =>
        section.value?.querySelector<HTMLElement>(selector)?.focus(),
    );
}

function addLine() {
    props.form.lines.push({
        description: '',
        quantity: '',
        unit_cost: '',
        amount: '',
    });
    keys.value.push(nextKey++);
    focus(`#${id(props.form.lines.length - 1, 'description')}`);
}

function removeLine(index: number) {
    props.form.lines.splice(index, 1);
    keys.value.splice(index, 1);

    // Errors are keyed by line position, so they no longer match the rows.
    props.form.clearErrors(
        ...Object.keys(props.form.errors).filter((key) =>
            key.startsWith('lines.'),
        ),
    );

    focus(
        props.form.lines.length > index
            ? `#${id(index, 'description')}`
            : '#quote-lines-add',
    );
}
</script>

<template>
    <section
        ref="section"
        class="grid gap-4"
        aria-labelledby="quote-lines-title"
    >
        <div class="grid gap-1">
            <h3 id="quote-lines-title" class="font-medium">
                Line items (optional)
            </h3>
            <p class="text-sm text-muted-foreground">
                Copy the contractor’s itemized lines if the bid lists them. The
                quoted amount stays the recorded total. A blank line amount is
                quantity × unit cost, rounded half up to the currency’s smallest
                unit.
            </p>
        </div>
        <InputError
            id="quote-lines-error"
            role="alert"
            :message="form.errors.lines"
        />

        <ol v-if="form.lines.length" class="grid gap-3">
            <li
                v-for="(line, index) in form.lines"
                :key="keys[index]"
                class="rounded-md border p-3"
            >
                <div
                    role="group"
                    :aria-labelledby="`quote-lines-${index}-title`"
                    class="grid gap-3"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h4
                            :id="`quote-lines-${index}-title`"
                            class="text-sm font-medium"
                        >
                            Line {{ index + 1 }}
                        </h4>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="removeLine(index)"
                        >
                            <Trash2 />
                            Remove<span class="sr-only">
                                line {{ index + 1 }}</span
                            >
                        </Button>
                    </div>
                    <InputError
                        role="alert"
                        :message="form.errors[`lines.${index}`]"
                    />
                    <div class="grid gap-2">
                        <Label :for="id(index, 'description')"
                            >Description</Label
                        >
                        <Textarea
                            v-bind="described(index, 'description')"
                            v-model="line.description"
                            rows="2"
                            maxlength="2000"
                            placeholder="Porcelain floor tile, supply and install"
                        />
                        <InputError
                            :id="`${id(index, 'description')}-error`"
                            role="alert"
                            :message="error(index, 'description')"
                        />
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div
                            v-for="field in fields"
                            :key="field.key"
                            class="grid content-start gap-2"
                        >
                            <Label :for="id(index, field.key)">{{
                                field.label
                            }}</Label>
                            <Input
                                v-bind="described(index, field.key)"
                                v-model="line[field.key]"
                                :inputmode="field.inputmode"
                                :maxlength="field.max"
                            />
                            <InputError
                                :id="`${id(index, field.key)}-error`"
                                role="alert"
                                :message="error(index, field.key)"
                            />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label :for="id(index, 'amount')"
                                >Line amount</Label
                            >
                            <Input
                                v-bind="described(index, 'amount')"
                                v-model="line.amount"
                                inputmode="decimal"
                                maxlength="16"
                            />
                            <p
                                v-if="calculated(line)"
                                :id="id(index, 'calculated')"
                                class="text-sm text-muted-foreground"
                            >
                                Calculated:
                                <span class="tabular-nums">{{
                                    calculated(line)
                                }}</span>
                            </p>
                            <InputError
                                :id="`${id(index, 'amount')}-error`"
                                role="alert"
                                :message="error(index, 'amount')"
                            />
                        </div>
                    </div>
                </div>
            </li>
        </ol>

        <Button
            id="quote-lines-add"
            type="button"
            variant="outline"
            class="w-fit"
            @click="addLine"
        >
            <Plus />
            Add line
        </Button>

        <Alert v-if="summary && difference" role="status">
            <TriangleAlert />
            <AlertTitle>Line items differ from the quoted amount</AlertTitle>
            <AlertDescription>
                <p>
                    Line items add up to
                    <span class="tabular-nums">{{ money(summary.sum!) }}</span>;
                    the quoted amount is
                    <span class="tabular-nums">{{ money(summary.total!) }}</span
                    >, a difference of
                    <span class="tabular-nums">{{
                        money(difference.minor)
                    }}</span>
                    {{ difference.over ? 'over' : 'under' }} the quote. The
                    quoted amount is recorded as the total.
                </p>
                <p v-if="summary.linesWithoutAmount">
                    {{ summary.linesWithoutAmount }}
                    {{
                        summary.linesWithoutAmount === 1
                            ? 'line has'
                            : 'lines have'
                    }}
                    no amount and
                    {{ summary.linesWithoutAmount === 1 ? 'is' : 'are' }}
                    not included.
                </p>
            </AlertDescription>
        </Alert>
        <p
            v-else-if="matchMessage"
            role="status"
            class="text-sm text-muted-foreground"
        >
            {{ matchMessage }}
        </p>
    </section>
</template>
