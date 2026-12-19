<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    destroy,
    position,
    store,
    update,
} from '@/routes/properties/projects/comparison-criteria';
import type {
    ComparisonCriterion,
    ComparisonCriterionLimits,
    QuoteOption,
} from '@/types/quote';

const props = defineProps<{
    propertyId: number;
    projectId: number;
    archived: boolean;
    criteria: ComparisonCriterion[];
    types: QuoteOption[];
    limits: ComparisonCriterionLimits;
}>();

const editorOpen = ref(false);
const removeOpen = ref(false);
const editing = ref<ComparisonCriterion | null>(null);
const removing = ref<ComparisonCriterion | null>(null);
const moving = ref<number | null>(null);
const form = useForm({ label: '', type: 'text' });
const removeForm = useForm({});
let dialogTrigger: HTMLElement | null = null;

const atLimit = computed(() => props.criteria.length >= props.limits.count);

function onHttpException({ status }: { status: number }) {
    toast.error(
        status === 403 || status === 404
            ? 'This criterion or project is no longer available. Reload the page.'
            : 'The request failed. Try again.',
    );

    return false;
}

function onNetworkError() {
    toast.error('The request failed. Check your connection and try again.');

    return false;
}

function onError(errors: Record<string, string>) {
    const message = Object.values(errors)[0];

    if (message) {
        toast.error(message);
    }
}

function openEditor(event: MouseEvent, criterion: ComparisonCriterion | null) {
    dialogTrigger = event.currentTarget as HTMLElement;
    editing.value = criterion;
    form.label = criterion?.label ?? '';
    form.type = criterion?.type ?? 'text';
    form.clearErrors();
    editorOpen.value = true;
}

function save() {
    const action = editing.value
        ? update([props.propertyId, props.projectId, editing.value.id])
        : store([props.propertyId, props.projectId]);

    form.submit(action, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => (editorOpen.value = false),
        onHttpException,
        onNetworkError,
    });
}

function confirmRemove(event: MouseEvent, criterion: ComparisonCriterion) {
    dialogTrigger = event.currentTarget as HTMLElement;
    removing.value = criterion;
    removeOpen.value = true;
}

function remove() {
    if (!removing.value) {
        return;
    }

    removeForm.submit(
        destroy([props.propertyId, props.projectId, removing.value.id]),
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (removeOpen.value = false),
            onError,
            onHttpException,
            onNetworkError,
        },
    );
}

/** Moves a criterion one place and keeps focus on its move buttons. */
function move(criterion: ComparisonCriterion, offset: -1 | 1) {
    const target = props.criteria.indexOf(criterion) + 1 + offset;

    router.patch(
        position.url([props.propertyId, props.projectId, criterion.id]),
        { position: target },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (moving.value = criterion.id),
            onFinish: () => (moving.value = null),
            onSuccess: () => {
                void nextTick(() => {
                    const last = target === props.criteria.length;
                    const direction =
                        (offset === -1 && target > 1) || last ? 'up' : 'down';

                    document
                        .getElementById(
                            `criterion-${criterion.id}-${direction}`,
                        )
                        ?.focus();
                });
            },
            onError,
            onHttpException,
            onNetworkError,
        },
    );
}

function restoreFocus(event: Event) {
    event.preventDefault();
    const target = dialogTrigger?.isConnected
        ? dialogTrigger
        : document.getElementById('add-criterion');

    target?.focus();
    dialogTrigger = null;
}
</script>

<template>
    <Card>
        <CardHeader class="flex flex-wrap items-start justify-between gap-3">
            <div class="grid gap-1.5">
                <CardTitle id="criteria-title">Project criteria</CardTitle>
                <CardDescription
                    >Your own questions for every contractor on this project,
                    shown after the standard rows in this order. Answers are
                    comparison notes; they never change a quote's recorded
                    terms.</CardDescription
                >
            </div>
            <Button
                v-if="!archived"
                id="add-criterion"
                type="button"
                variant="outline"
                :disabled="atLimit"
                @click="openEditor($event, null)"
            >
                <Plus />
                Add criterion
            </Button>
        </CardHeader>
        <CardContent class="grid gap-3">
            <p v-if="archived" class="text-sm text-muted-foreground">
                This project is archived, so its criteria are read-only.
            </p>
            <p v-else-if="atLimit" class="text-sm text-muted-foreground">
                This project has the maximum of {{ limits.count }} criteria.
                Remove one to add another.
            </p>
            <ol
                v-if="criteria.length"
                aria-labelledby="criteria-title"
                class="divide-y rounded-md border"
                :aria-busy="moving !== null"
            >
                <li
                    v-for="(criterion, index) in criteria"
                    :key="criterion.id"
                    class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3"
                >
                    <div class="flex min-w-0 flex-wrap items-center gap-2">
                        <span class="text-sm text-muted-foreground tabular-nums"
                            >{{ index + 1 }}.</span
                        >
                        <span class="min-w-0 font-medium wrap-anywhere">{{
                            criterion.label
                        }}</span>
                        <Badge variant="outline">{{
                            criterion.type_label
                        }}</Badge>
                    </div>
                    <div v-if="!archived" class="flex flex-wrap gap-1">
                        <Button
                            :id="`criterion-${criterion.id}-up`"
                            type="button"
                            size="icon-sm"
                            variant="ghost"
                            :aria-label="`Move ${criterion.label} up`"
                            :disabled="index === 0 || moving !== null"
                            @click="move(criterion, -1)"
                        >
                            <ArrowUp />
                        </Button>
                        <Button
                            :id="`criterion-${criterion.id}-down`"
                            type="button"
                            size="icon-sm"
                            variant="ghost"
                            :aria-label="`Move ${criterion.label} down`"
                            :disabled="
                                index === criteria.length - 1 || moving !== null
                            "
                            @click="move(criterion, 1)"
                        >
                            <ArrowDown />
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            :aria-label="`Edit ${criterion.label}`"
                            @click="openEditor($event, criterion)"
                        >
                            <Pencil />
                            Edit
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            :aria-label="`Remove ${criterion.label}`"
                            @click="confirmRemove($event, criterion)"
                        >
                            <Trash2 />
                            Remove
                        </Button>
                    </div>
                </li>
            </ol>
            <p v-else class="text-sm text-muted-foreground">
                No criteria yet. Add questions such as “Grout sealing” or “Daily
                cleanup” to compare every version on them.
            </p>
            <p class="sr-only" role="status">
                {{ moving !== null ? 'Saving criteria order…' : '' }}
            </p>
        </CardContent>

        <Dialog v-model:open="editorOpen">
            <DialogContent @close-auto-focus="restoreFocus">
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? 'Edit criterion' : 'Add criterion'
                    }}</DialogTitle>
                    <DialogDescription
                        >Name a question to ask every contractor on this
                        project.</DialogDescription
                    >
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <div class="grid gap-2">
                        <Label for="criterion-label">Label</Label>
                        <Input
                            id="criterion-label"
                            v-model="form.label"
                            required
                            :maxlength="limits.label"
                            :aria-invalid="!!form.errors.label"
                            :aria-describedby="
                                form.errors.label
                                    ? 'criterion-label-error'
                                    : undefined
                            "
                        />
                        <InputError
                            id="criterion-label-error"
                            role="alert"
                            :message="form.errors.label"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="criterion-type">Answer type</Label>
                        <Select v-model="form.type">
                            <SelectTrigger
                                id="criterion-type"
                                class="w-full"
                                :aria-invalid="!!form.errors.type"
                                :aria-describedby="
                                    form.errors.type
                                        ? 'criterion-type-error'
                                        : 'criterion-type-hint'
                                "
                                ><SelectValue
                            /></SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in types"
                                    :key="option.value"
                                    :value="option.value"
                                    >{{ option.label }}</SelectItem
                                >
                            </SelectContent>
                        </Select>
                        <p
                            id="criterion-type-hint"
                            class="text-sm text-muted-foreground"
                        >
                            The type can change only until answers are recorded.
                        </p>
                        <InputError
                            id="criterion-type-error"
                            role="alert"
                            :message="form.errors.type"
                        />
                    </div>
                    <DialogFooter>
                        <DialogClose as-child>
                            <Button type="button" variant="outline"
                                >Cancel</Button
                            >
                        </DialogClose>
                        <Button type="submit" :disabled="form.processing">
                            {{ form.processing ? 'Saving…' : 'Save criterion' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="removeOpen">
            <DialogContent @close-auto-focus="restoreFocus">
                <DialogHeader>
                    <DialogTitle>Remove criterion?</DialogTitle>
                    <DialogDescription class="wrap-anywhere">
                        {{ removing?.label }} and its answers for every version
                        will be removed. Quotes and their recorded terms are not
                        changed.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="removeForm.processing"
                        @click="remove"
                    >
                        {{
                            removeForm.processing
                                ? 'Removing…'
                                : 'Remove criterion'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </Card>
</template>
