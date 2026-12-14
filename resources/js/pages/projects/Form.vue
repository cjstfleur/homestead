<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { computed, nextTick, useTemplateRef, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import {
    create,
    edit,
    index,
    show,
    store,
    update,
} from '@/routes/properties/projects';
import type { Property } from '@/types';
import type {
    ProjectDetail,
    ProjectOption,
    ProjectRoom,
} from '@/types/project';

const props = defineProps<{
    property: Pick<Property, 'id' | 'name' | 'currency'>;
    project: ProjectDetail | null;
    rooms: ProjectRoom[];
    priorities: ProjectOption[];
    currencies: (ProjectOption & { digits: number })[];
}>();

const editor = useTemplateRef<HTMLFormElement>('editor');
const wholeProperty = 'whole-property';
const form = useForm({
    title: props.project?.title ?? '',
    scope: props.project?.scope ?? '',
    room_id: props.project?.room?.id.toString() ?? wholeProperty,
    priority: props.project?.priority ?? 'medium',
    budget: props.project?.budget ?? '',
    currency: props.project?.currency ?? props.property.currency,
    target_start_date: props.project?.target_start_date ?? '',
    target_end_date: props.project?.target_end_date ?? '',
    notes: props.project?.notes ?? '',
});

const heading = computed(() =>
    props.project ? 'Edit project' : 'New project',
);
const cancel = computed(() =>
    props.project
        ? show([props.property.id, props.project.id])
        : index(props.property.id),
);
const budgetExample = computed(() => {
    const digits =
        props.currencies.find(({ value }) => value === form.currency)?.digits ??
        2;

    return digits ? `1200.${'0'.repeat(digits)}` : '1200';
});

watchEffect(() => {
    const { property, project } = props;

    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(
            property,
            {
                title: 'Projects',
                href: index(property.id),
            },
            ...(project
                ? [
                      {
                          title: project.title,
                          href: show([property.id, project.id]),
                      },
                      { title: 'Edit', href: edit([property.id, project.id]) },
                  ]
                : [{ title: 'New project', href: create(property.id) }]),
        ),
    });
});

function field(name: keyof typeof form.errors) {
    return {
        id: `project-${name}`,
        'aria-invalid': !!form.errors[name],
        'aria-describedby': form.errors[name]
            ? `project-${name}-error`
            : undefined,
    };
}

function save() {
    const action = props.project
        ? update([props.property.id, props.project.id])
        : store(props.property.id);

    form.transform((data) => ({
        ...data,
        room_id: data.room_id === wholeProperty ? null : data.room_id,
    })).submit(action, {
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
                    ? 'This property or project is no longer available.'
                    : 'The project could not be saved. Try again.',
            );

            return false;
        },
        onNetworkError: () => {
            toast.error(
                'The project could not be saved. Check your connection and try again.',
            );

            return false;
        },
    });
}
</script>

<template>
    <div class="flex w-full max-w-3xl flex-1 flex-col gap-6 p-4">
        <Head :title="heading" />
        <h1 class="text-2xl font-semibold tracking-tight">{{ heading }}</h1>
        <Card>
            <CardContent>
                <form
                    ref="editor"
                    class="grid gap-6"
                    :aria-busy="form.processing"
                    @submit.prevent="save"
                >
                    <div class="grid gap-2">
                        <Label for="project-title">Title</Label>
                        <Input
                            v-bind="field('title')"
                            v-model="form.title"
                            required
                            maxlength="255"
                        />
                        <InputError
                            id="project-title-error"
                            role="alert"
                            :message="form.errors.title"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="project-scope">Scope (optional)</Label>
                        <Textarea
                            v-bind="field('scope')"
                            v-model="form.scope"
                            rows="4"
                            maxlength="20000"
                        />
                        <InputError
                            id="project-scope-error"
                            role="alert"
                            :message="form.errors.scope"
                        />
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="grid content-start gap-2">
                            <Label for="project-room_id">Room or area</Label>
                            <Select v-model="form.room_id">
                                <SelectTrigger
                                    v-bind="field('room_id')"
                                    class="w-full"
                                    ><SelectValue
                                /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem :value="wholeProperty"
                                        >Whole property</SelectItem
                                    >
                                    <SelectItem
                                        v-for="room in rooms"
                                        :key="room.id"
                                        :value="room.id.toString()"
                                    >
                                        {{ room.name
                                        }}{{
                                            room.archived ? ' (archived)' : ''
                                        }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError
                                id="project-room_id-error"
                                role="alert"
                                :message="form.errors.room_id"
                            />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="project-priority">Priority</Label>
                            <Select v-model="form.priority">
                                <SelectTrigger
                                    v-bind="field('priority')"
                                    class="w-full"
                                    ><SelectValue
                                /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="priority in priorities"
                                        :key="priority.value"
                                        :value="priority.value"
                                    >
                                        {{ priority.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError
                                id="project-priority-error"
                                role="alert"
                                :message="form.errors.priority"
                            />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="project-budget"
                                >Target budget (optional)</Label
                            >
                            <Input
                                v-bind="field('budget')"
                                v-model="form.budget"
                                inputmode="decimal"
                                maxlength="16"
                                :placeholder="budgetExample"
                            />
                            <InputError
                                id="project-budget-error"
                                role="alert"
                                :message="form.errors.budget"
                            />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="project-currency">Currency</Label>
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
                                id="project-currency-error"
                                role="alert"
                                :message="form.errors.currency"
                            />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="project-target_start_date"
                                >Target start date (optional)</Label
                            >
                            <Input
                                v-bind="field('target_start_date')"
                                v-model="form.target_start_date"
                                type="date"
                            />
                            <InputError
                                id="project-target_start_date-error"
                                role="alert"
                                :message="form.errors.target_start_date"
                            />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="project-target_end_date"
                                >Target end date (optional)</Label
                            >
                            <Input
                                v-bind="field('target_end_date')"
                                v-model="form.target_end_date"
                                type="date"
                            />
                            <InputError
                                id="project-target_end_date-error"
                                role="alert"
                                :message="form.errors.target_end_date"
                            />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="project-notes">Notes (optional)</Label>
                        <Textarea
                            v-bind="field('notes')"
                            v-model="form.notes"
                            rows="4"
                            maxlength="20000"
                        />
                        <InputError
                            id="project-notes-error"
                            role="alert"
                            :message="form.errors.notes"
                        />
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button type="submit" :disabled="form.processing">
                            {{ form.processing ? 'Saving…' : 'Save project' }}
                        </Button>
                        <Button as-child variant="outline"
                            ><Link :href="cancel">Cancel</Link></Button
                        >
                    </div>
                    <p class="sr-only" role="status">
                        {{ form.processing ? 'Saving project…' : '' }}
                    </p>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
