<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PropertyController from '@/actions/App/Http/Controllers/PropertyController';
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
    DialogTrigger,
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
import type { CurrencyOption, Property } from '@/types';

const props = defineProps<{
    property?: Property;
    timezones: string[];
    currencies: CurrencyOption[];
}>();

const open = ref(false);

const isEditing = computed(() => props.property !== undefined);

const formAction = computed(() =>
    props.property
        ? PropertyController.update.form(props.property.id)
        : PropertyController.store.form(),
);

const browserTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone;

const defaultTimezone = computed(
    () =>
        props.property?.timezone ??
        (props.timezones.includes(browserTimezone) ? browserTimezone : 'UTC'),
);

const defaultCurrency = computed(() => props.property?.currency ?? 'USD');
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <slot />
        </DialogTrigger>
        <DialogContent>
            <Form
                v-bind="formAction"
                :options="{ preserveScroll: true }"
                class="space-y-6"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogHeader>
                    <DialogTitle>
                        {{ isEditing ? 'Edit property' : 'New property' }}
                    </DialogTitle>
                    <DialogDescription>
                        Prices for this property use its currency. A change
                        applies only to new records.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="property-name">Name</Label>
                    <Input
                        id="property-name"
                        name="name"
                        :default-value="property?.name"
                        required
                        maxlength="255"
                        placeholder="Main house"
                        :aria-invalid="errors.name ? true : undefined"
                    />
                    <InputError :message="errors.name" />
                </div>

                <div class="grid gap-2">
                    <Label for="property-address">
                        Address
                        <span class="font-normal text-muted-foreground">
                            (optional)
                        </span>
                    </Label>
                    <Input
                        id="property-address"
                        name="address"
                        :default-value="property?.address ?? undefined"
                        maxlength="500"
                        autocomplete="street-address"
                        :aria-invalid="errors.address ? true : undefined"
                    />
                    <InputError :message="errors.address" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="property-timezone">Timezone</Label>
                        <Select
                            name="timezone"
                            :default-value="defaultTimezone"
                            required
                        >
                            <SelectTrigger
                                id="property-timezone"
                                class="w-full"
                                :aria-invalid="
                                    errors.timezone ? true : undefined
                                "
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="timezone in timezones"
                                    :key="timezone"
                                    :value="timezone"
                                >
                                    {{ timezone }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="errors.timezone" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="property-currency">Currency</Label>
                        <Select
                            name="currency"
                            :default-value="defaultCurrency"
                            required
                        >
                            <SelectTrigger
                                id="property-currency"
                                class="w-full"
                                :aria-invalid="
                                    errors.currency ? true : undefined
                                "
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="currency in currencies"
                                    :key="currency.value"
                                    :value="currency.value"
                                >
                                    {{ currency.value }} · {{ currency.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="errors.currency" />
                    </div>
                </div>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        {{ isEditing ? 'Save changes' : 'Create property' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
