<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { update } from '@/routes/properties/projects/quotes/versions/comparison-values';
import type {
    ComparisonColumn,
    ComparisonCriterion,
    QuoteOption,
} from '@/types/quote';

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    propertyId: number;
    projectId: number;
    column: ComparisonColumn | null;
    criteria: ComparisonCriterion[];
    coverages: QuoteOption[];
    textMax: number;
}>();

const emit = defineEmits<{ closeAutoFocus: [event: Event] }>();

const UNKNOWN = 'unknown';

type Answer = { criterion_id: number; value: string };

const form = useForm({
    values: [] as Answer[],
});
/**
 * Each criterion's answer and type as first shown in this dialog, by criterion
 * id, so only answers changed here are sent.
 */
const initial = ref(new Map<number, { value: string; type: string }>());
/** The criterion id of each submitted answer, in the order they were sent. */
const submitted = ref<number[]>([]);
/** Explains entered answers dropped because their criteria were removed or retyped meanwhile. */
const notice = ref<string | null>(null);

const criteriaById = computed(
    () => new Map(props.criteria.map((criterion) => [criterion.id, criterion])),
);
/** The fields, paired with their criterion by id rather than by position. */
const fields = computed(() =>
    form.values.flatMap((answer) => {
        const criterion = criteriaById.value.get(answer.criterion_id);

        return criterion ? [{ criterion, answer }] : [];
    }),
);

/** Errors are keyed by submitted entry, such as values.0.value. */
const errors = computed<Partial<Record<string, string>>>(() => form.errors);
const generalError = computed(
    () =>
        errors.value.values ??
        Object.entries(errors.value).find(([key]) =>
            key.endsWith('.criterion_id'),
        )?.[1],
);

function savedValue(criterion: ComparisonCriterion): string {
    return (
        props.column?.criteria.find(
            (answer) => answer.criterion_id === criterion.id,
        )?.value ?? (criterion.type === 'coverage' ? UNKNOWN : '')
    );
}

/**
 * Pairs the fields with the current criteria by id. Entered answers are kept
 * for criteria that still exist with the same type; criteria removed since
 * opening are dropped, and new or retyped ones start from their saved answer.
 */
function reconcile(keepEntered: boolean) {
    const entered = new Map(
        keepEntered
            ? form.values.map((answer) => [answer.criterion_id, answer.value])
            : [],
    );
    const previous = keepEntered
        ? initial.value
        : new Map<number, { value: string; type: string }>();
    const next = new Map<number, { value: string; type: string }>();
    const isChanged = (id: number) =>
        entered.get(id)?.trim() !== previous.get(id)?.value;
    /** Answers entered here whose criteria were removed or retyped meanwhile. */
    const dropped = [...entered.keys()].filter(
        (id) => !criteriaById.value.has(id) && isChanged(id),
    );

    form.values = props.criteria.map((criterion) => {
        const known = previous.get(criterion.id);

        if (known && known.type === criterion.type) {
            next.set(criterion.id, known);

            return {
                criterion_id: criterion.id,
                value: entered.get(criterion.id) ?? known.value,
            };
        }

        if (known && isChanged(criterion.id)) {
            dropped.push(criterion.id);
        }

        const value = savedValue(criterion);
        next.set(criterion.id, { value: value.trim(), type: criterion.type });

        return { criterion_id: criterion.id, value };
    });
    initial.value = next;

    if (dropped.length > 0) {
        submitted.value = [];
        form.clearErrors();
        notice.value =
            'Another member removed or changed a criterion you were answering, so that answer was dropped. Review the remaining answers and save again.';
    }
}

watch(open, (value) => {
    if (!value || !props.column) {
        return;
    }

    reconcile(false);
    submitted.value = [];
    notice.value = null;
    form.clearErrors();
});

watch(
    () => props.criteria,
    () => {
        if (open.value) {
            reconcile(true);
        }
    },
);

function fieldId(criterion: ComparisonCriterion): string {
    return `criterion-answer-${criterion.id}`;
}

/** The error for a field, matched by criterion to the position its answer was sent in. */
function fieldError(criterion: ComparisonCriterion): string | undefined {
    const position = submitted.value.indexOf(criterion.id);

    return position === -1
        ? undefined
        : errors.value[`values.${position}.value`];
}

function save() {
    const column = props.column;

    if (!column) {
        return;
    }

    // Sending untouched answers would overwrite what another member saved since this dialog opened.
    const changed = fields.value
        .map(({ answer }) => answer)
        .filter(
            (answer) =>
                answer.value.trim() !==
                initial.value.get(answer.criterion_id)?.value,
        );

    if (changed.length === 0) {
        form.clearErrors();
        open.value = false;
        toast.info('No answers changed.');

        return;
    }

    submitted.value = changed.map((answer) => answer.criterion_id);
    notice.value = null;
    form.transform(() => ({
        values: changed.map((answer) => ({ ...answer })),
    })).submit(
        update([props.propertyId, props.projectId, column.quote.id, column.id]),
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (open.value = false),
            onHttpException: ({ status }) => {
                toast.error(
                    status === 403 || status === 404
                        ? 'This version or project is no longer available. Reload the page.'
                        : 'The answers could not be saved. Try again.',
                );

                return false;
            },
            onNetworkError: () => {
                toast.error(
                    'The answers could not be saved. Check your connection and try again.',
                );

                return false;
            },
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="max-h-[90vh] overflow-y-auto"
            @close-auto-focus="emit('closeAutoFocus', $event)"
        >
            <DialogHeader>
                <DialogTitle>Criteria answers</DialogTitle>
                <DialogDescription v-if="column" class="wrap-anywhere"
                    >{{ column.contractor }}, version {{ column.version }}.
                    These notes are for comparison only; the quote's recorded
                    terms stay unchanged. Leave an answer empty or Unknown when
                    the quote does not say.</DialogDescription
                >
            </DialogHeader>
            <form class="grid gap-4" @submit.prevent="save">
                <InputError role="alert" :message="generalError" />
                <p
                    v-if="notice"
                    role="status"
                    class="text-sm text-muted-foreground"
                >
                    {{ notice }}
                </p>
                <div
                    v-for="{ criterion, answer } in fields"
                    :key="criterion.id"
                    class="grid gap-2"
                >
                    <Label :for="fieldId(criterion)" class="wrap-anywhere">{{
                        criterion.label
                    }}</Label>
                    <Select
                        v-if="criterion.type === 'coverage'"
                        v-model="answer.value"
                    >
                        <SelectTrigger
                            :id="fieldId(criterion)"
                            class="w-full"
                            :aria-invalid="!!fieldError(criterion)"
                            :aria-describedby="
                                fieldError(criterion)
                                    ? `${fieldId(criterion)}-error`
                                    : undefined
                            "
                            ><SelectValue
                        /></SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="option in coverages"
                                :key="option.value"
                                :value="option.value"
                                >{{ option.label }}</SelectItem
                            >
                        </SelectContent>
                    </Select>
                    <Textarea
                        v-else
                        :id="fieldId(criterion)"
                        v-model="answer.value"
                        rows="2"
                        :maxlength="textMax"
                        :aria-invalid="!!fieldError(criterion)"
                        :aria-describedby="
                            fieldError(criterion)
                                ? `${fieldId(criterion)}-error`
                                : undefined
                        "
                    />
                    <InputError
                        :id="`${fieldId(criterion)}-error`"
                        role="alert"
                        :message="fieldError(criterion)"
                    />
                </div>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="form.processing">
                        {{ form.processing ? 'Saving…' : 'Save answers' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
