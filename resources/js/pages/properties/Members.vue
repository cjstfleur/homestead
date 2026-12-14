<script setup lang="ts">
import { Form, Head, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import { CircleAlert, LogOut, Trash2, UserPlus } from '@lucide/vue';
import { computed, ref, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
import PropertyMemberController from '@/actions/App/Http/Controllers/PropertyMemberController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { propertyBreadcrumbs } from '@/lib/breadcrumbs';
import { index } from '@/routes/properties';
import type { Property, PropertyMember, PropertyRole } from '@/types';

const props = defineProps<{
    property: Pick<Property, 'id' | 'name' | 'role'>;
    members: PropertyMember[];
}>();

const page = usePage();

const roles: { value: PropertyRole; label: string }[] = [
    { value: 'member', label: 'Member' },
    { value: 'owner', label: 'Owner' },
];

const isOwner = computed(() => props.property.role === 'owner');

const ownerCount = computed(
    () => props.members.filter((member) => member.role === 'owner').length,
);

const isLastOwner = (member: PropertyMember) =>
    member.role === 'owner' && ownerCount.value === 1;

const membershipError = computed(
    () => page.props.errors.role ?? page.props.errors.member,
);

const updating = ref<number | null>(null);

const memberToRemove = ref<PropertyMember | null>(null);
const removing = ref(false);

/**
 * The page may be open from before the member was removed, or before the
 * user lost owner access or access to the property itself.
 */
const handleLostAccess = (response: { status: number }) => {
    if (response.status !== 403 && response.status !== 404) {
        return;
    }

    toast.error(
        response.status === 403
            ? 'You can no longer manage the members of this property.'
            : 'This member or property is no longer available.',
    );
    memberToRemove.value = null;
    router.reload({
        onHttpException: (reloadResponse) => {
            if (reloadResponse.status !== 404) {
                return;
            }

            router.visit(index());

            return false;
        },
    });

    return false;
};

const changeRole = (member: PropertyMember, role: unknown) => {
    if (typeof role !== 'string' || role === member.role) {
        return;
    }

    router.visit(
        PropertyMemberController.update([props.property.id, member.id]),
        {
            data: { role },
            preserveScroll: true,
            onStart: () => (updating.value = member.id),
            onFinish: () => (updating.value = null),
            onHttpException: handleLostAccess,
        },
    );
};

const removeMember = () => {
    if (!memberToRemove.value) {
        return;
    }

    router.visit(
        PropertyMemberController.destroy([
            props.property.id,
            memberToRemove.value.id,
        ]),
        {
            preserveScroll: true,
            onStart: () => (removing.value = true),
            onFinish: () => (removing.value = false),
            onSuccess: () => (memberToRemove.value = null),
            onError: () => (memberToRemove.value = null),
            onHttpException: handleLostAccess,
        },
    );
};

watchEffect(() => {
    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(props.property, {
            title: 'Members',
            href: PropertyMemberController.index(props.property.id),
        }),
    });
});
</script>

<template>
    <Head :title="`Members · ${property.name}`" />

    <div class="flex max-w-3xl flex-1 flex-col gap-6 p-4">
        <Heading
            title="Members"
            class="mb-0!"
            :description="
                isOwner
                    ? 'Owners and members can manage the records of this property. Only owners can change its settings and members.'
                    : 'Only owners can add or remove members.'
            "
        />

        <Card v-if="isOwner">
            <CardHeader>
                <CardTitle>Add a member</CardTitle>
                <CardDescription>
                    Enter the email address of an existing account. The person
                    gets access right away.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <Form
                    v-bind="PropertyMemberController.store.form(property.id)"
                    :options="{ preserveScroll: true }"
                    reset-on-success
                    class="grid gap-4 sm:grid-cols-[1fr_10rem_auto] sm:items-start"
                    v-slot="{ errors, processing }"
                >
                    <div class="grid gap-2">
                        <Label for="member-email">Email address</Label>
                        <Input
                            id="member-email"
                            name="email"
                            type="email"
                            required
                            maxlength="255"
                            autocomplete="off"
                            placeholder="name@example.com"
                            :aria-invalid="errors.email ? true : undefined"
                            :aria-describedby="
                                errors.email ? 'member-email-error' : undefined
                            "
                        />
                        <InputError
                            id="member-email-error"
                            :message="errors.email"
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label for="member-role">Role</Label>
                        <Select name="role" default-value="member" required>
                            <SelectTrigger
                                id="member-role"
                                class="w-full"
                                :aria-invalid="errors.role ? true : undefined"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="role in roles"
                                    :key="role.value"
                                    :value="role.value"
                                >
                                    {{ role.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="errors.role" />
                    </div>

                    <Button
                        type="submit"
                        class="sm:mt-[1.375rem]"
                        :disabled="processing"
                    >
                        <UserPlus />
                        Add
                    </Button>
                </Form>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>
                    {{ members.length }}
                    {{ members.length === 1 ? 'person has' : 'people have' }}
                    access
                </CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4">
                <Alert
                    v-if="membershipError"
                    variant="destructive"
                    role="alert"
                >
                    <CircleAlert />
                    <AlertDescription>{{ membershipError }}</AlertDescription>
                </Alert>

                <ul class="divide-y" aria-label="Members">
                    <li
                        v-for="member in members"
                        :key="member.id"
                        class="flex flex-col gap-3 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0 space-y-1">
                            <p class="flex flex-wrap items-center gap-2">
                                <span class="truncate font-medium">
                                    {{ member.name }}
                                </span>
                                <Badge
                                    v-if="member.is_current_user"
                                    variant="outline"
                                >
                                    You
                                </Badge>
                            </p>
                            <p class="truncate text-sm text-muted-foreground">
                                {{ member.email }}
                            </p>
                        </div>

                        <div v-if="isOwner" class="flex items-center gap-2">
                            <Select
                                :model-value="member.role"
                                :disabled="
                                    isLastOwner(member) ||
                                    updating === member.id
                                "
                                @update:model-value="
                                    (role) => changeRole(member, role)
                                "
                            >
                                <SelectTrigger
                                    class="w-32"
                                    :aria-label="`Role of ${member.name}`"
                                    :title="
                                        isLastOwner(member)
                                            ? 'A property needs at least one owner'
                                            : undefined
                                    "
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="role in roles"
                                        :key="role.value"
                                        :value="role.value"
                                    >
                                        {{ role.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <Button
                                variant="outline"
                                size="icon"
                                :disabled="isLastOwner(member)"
                                :aria-label="
                                    member.is_current_user
                                        ? 'Leave this property'
                                        : `Remove ${member.name}`
                                "
                                :title="
                                    isLastOwner(member)
                                        ? 'A property needs at least one owner'
                                        : undefined
                                "
                                @click="memberToRemove = member"
                            >
                                <LogOut v-if="member.is_current_user" />
                                <Trash2 v-else />
                            </Button>
                        </div>
                        <Badge
                            v-else
                            variant="secondary"
                            class="self-start capitalize sm:self-auto"
                        >
                            {{ member.role }}
                        </Badge>
                    </li>
                </ul>

                <p
                    v-if="isOwner && ownerCount === 1"
                    class="text-sm text-muted-foreground"
                >
                    The only owner cannot be removed or made a member. Make
                    someone else an owner first.
                </p>
            </CardContent>
        </Card>

        <Dialog
            :open="memberToRemove !== null"
            @update:open="(open) => !open && (memberToRemove = null)"
        >
            <DialogContent v-if="memberToRemove">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            memberToRemove.is_current_user
                                ? `Leave ${property.name}?`
                                : `Remove ${memberToRemove.name}?`
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            memberToRemove.is_current_user
                                ? 'You will lose access to this property and its records right away. An owner can add you again.'
                                : `${memberToRemove.name} will lose access to this property and its records right away. Their account and the property records are kept.`
                        }}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        :disabled="removing"
                        @click="removeMember"
                    >
                        {{
                            memberToRemove.is_current_user
                                ? 'Leave property'
                                : 'Remove member'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
