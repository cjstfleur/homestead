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
/** Each answer as the dialog opened, so only answers changed here are sent. */
const initial = ref(new Map<number, string>());
/** The field index of each submitted answer, in the order they were sent. */
const submitted = ref<number[]>([]);

/** Errors are keyed by submitted entry, such as values.0.value. */
const errors = computed<Partial<Record<string, string>>>(() => form.errors);
const generalError = computed(
    () =>
        errors.value.values ??
        Object.entries(errors.value).find(([key]) =>
            key.endsWith('.criterion_id'),
        )?.[1],
);

watch(open, (value) => {
    if (!value || !props.column) {
        return;
    }

    const answers = new Map(
        props.column.criteria.map((answer) => [
            answer.criterion_id,
            answer.value,
        ]),
    );

    form.values = props.criteria.map((criterion) => ({
        criterion_id: criterion.id,
        value:
            answers.get(criterion.id) ??
            (criterion.type === 'coverage' ? UNKNOWN : ''),
    }));
    initial.value = new Map(
        form.values.map((answer) => [answer.criterion_id, answer.value.trim()]),
    );
    submitted.value = [];
    form.clearErrors();
});

function fieldId(index: number): string {
    return `criterion-answer-${index}`;
}

/** The error for a field, matched to the position its answer was sent in. */
function fieldError(index: number): string | undefined {
    const position = submitted.value.indexOf(index);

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
    const changed = form.values.flatMap((answer, index) =>
        answer.value.trim() === initial.value.get(answer.criterion_id)
            ? []
            : [index],
    );

    if (changed.length === 0) {
        form.clearErrors();
        open.value = false;
        toast.info('No answers changed.');

        return;
    }

    submitted.value = changed;
    form.transform((data) => ({
        values: changed.map((index) => data.values[index]),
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
                <div
                    v-for="(criterion, index) in criteria"
                    :key="criterion.id"
                    class="grid gap-2"
                >
                    <template v-if="form.values[index]">
                        <Label :for="fieldId(index)" class="wrap-anywhere">{{
                            criterion.label
                        }}</Label>
                        <Select
                            v-if="criterion.type === 'coverage'"
                            v-model="form.values[index].value"
                        >
                            <SelectTrigger
                                :id="fieldId(index)"
                                class="w-full"
                                :aria-invalid="!!fieldError(index)"
                                :aria-describedby="
                                    fieldError(index)
                                        ? `${fieldId(index)}-error`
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
                            :id="fieldId(index)"
                            v-model="form.values[index].value"
                            rows="2"
                            :maxlength="textMax"
                            :aria-invalid="!!fieldError(index)"
                            :aria-describedby="
                                fieldError(index)
                                    ? `${fieldId(index)}-error`
                                    : undefined
                            "
                        />
                        <InputError
                            :id="`${fieldId(index)}-error`"
                            role="alert"
                            :message="fieldError(index)"
                        />
                    </template>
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
