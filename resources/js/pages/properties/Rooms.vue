<script setup lang="ts">
import { Head, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import { Archive, Pencil, Plus } from '@lucide/vue';
import { reactive, ref, watch, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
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
import { index as propertiesIndex } from '@/routes/properties';
import { archive, index, store, update } from '@/routes/properties/rooms';
import type { Property } from '@/types';

type Room = {
    id: number;
    name: string;
    archived_at: string | null;
};

const props = defineProps<{
    property: Pick<Property, 'id' | 'name'>;
    rooms: {
        data: Room[];
        current_page: number;
        last_page: number;
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    filters: {
        search: string;
        status: 'active' | 'archived' | 'all';
        sort: 'asc' | 'desc';
    };
}>();

const filters = reactive({ ...props.filters });
const loading = ref(false);
const editorOpen = ref(false);
const archiveOpen = ref(false);
const editingRoom = ref<Room | null>(null);
const archivingRoom = ref<Room | null>(null);
const roomForm = useForm({ name: '' });
const archiveForm = useForm({});
let dialogTrigger: HTMLElement | null = null;

watch(
    () => props.filters,
    (value) => Object.assign(filters, value),
);
watch(
    () => props.property.id,
    () => {
        editorOpen.value = false;
        archiveOpen.value = false;
    },
);

watchEffect(() => {
    setLayoutProps({
        breadcrumbs: propertyBreadcrumbs(props.property, {
            title: 'Rooms',
            href: index(props.property.id),
        }),
    });
});

function onNetworkError() {
    toast.error('The request failed. Check your connection and try again.');

    return false;
}

function onHttpException(response: { status: number }) {
    if (response.status === 404 || response.status === 403) {
        toast.error('This property or area is no longer available.');
        router.visit(propertiesIndex());
    } else {
        toast.error('The request failed. Try again.');
    }

    return false;
}

function loadRooms(url: string, data?: typeof props.filters) {
    router.get(url, data, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
        onHttpException,
        onNetworkError,
    });
}

function openEditor(event: MouseEvent, room: Room | null = null) {
    dialogTrigger = event.currentTarget as HTMLElement;
    editingRoom.value = room;
    roomForm.name = room?.name ?? '';
    roomForm.clearErrors();
    editorOpen.value = true;
}

function saveRoom() {
    const action = editingRoom.value
        ? update([props.property.id, editingRoom.value.id])
        : store(props.property.id);

    roomForm.submit(action, {
        preserveScroll: true,
        onSuccess: () => (editorOpen.value = false),
        onHttpException,
        onNetworkError,
    });
}

function confirmArchive(event: MouseEvent, room: Room) {
    dialogTrigger = event.currentTarget as HTMLElement;
    archivingRoom.value = room;
    archiveOpen.value = true;
}

function archiveRoom() {
    if (!archivingRoom.value) {
        return;
    }

    archiveForm.submit(archive([props.property.id, archivingRoom.value.id]), {
        preserveScroll: true,
        onSuccess: () => (archiveOpen.value = false),
        onHttpException,
        onNetworkError,
    });
}

function restoreFocus(event: Event) {
    event.preventDefault();
    const target = dialogTrigger?.isConnected
        ? dialogTrigger
        : document.getElementById('add-room');

    target?.focus();
    dialogTrigger = null;
}
</script>

<template>
    <div class="flex w-full max-w-4xl flex-1 flex-col gap-6 p-4">
        <Head :title="`Rooms · ${property.name}`" />

        <div class="flex flex-wrap items-start justify-between gap-3">
            <Heading
                title="Rooms"
                description="Manage rooms and outdoor areas for this property."
                class="mb-0!"
            />
            <Button id="add-room" type="button" @click="openEditor($event)">
                <Plus />
                Add area
            </Button>
        </div>

        <form
            class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_8rem_8rem_auto] sm:items-end"
            @submit.prevent="loadRooms(index.url(property.id), filters)"
        >
            <div class="grid gap-2">
                <Label for="room-search">Search by name</Label>
                <Input
                    id="room-search"
                    v-model="filters.search"
                    type="search"
                    maxlength="255"
                />
            </div>
            <div class="grid gap-2">
                <Label for="room-status">Status</Label>
                <Select v-model="filters.status">
                    <SelectTrigger id="room-status" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="active">Active</SelectItem>
                        <SelectItem value="archived">Archived</SelectItem>
                        <SelectItem value="all">All areas</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid gap-2">
                <Label for="room-sort">Sort by name</Label>
                <Select v-model="filters.sort">
                    <SelectTrigger id="room-sort" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="asc">A to Z</SelectItem>
                        <SelectItem value="desc">Z to A</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <Button type="submit" variant="outline" :disabled="loading">
                Apply
            </Button>
        </form>

        <p class="sr-only" role="status">
            {{ loading ? 'Loading areas…' : '' }}
        </p>
        <Card class="gap-0 py-0" :aria-busy="loading">
            <ul v-if="rooms.data.length" aria-label="Areas" class="divide-y">
                <li
                    v-for="room in rooms.data"
                    :key="room.id"
                    class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3"
                >
                    <div class="flex min-w-0 flex-wrap items-center gap-2">
                        <span class="min-w-0 font-medium wrap-anywhere">{{
                            room.name
                        }}</span>
                        <Badge
                            :variant="
                                room.archived_at ? 'outline' : 'secondary'
                            "
                        >
                            {{ room.archived_at ? 'Archived' : 'Active' }}
                        </Badge>
                    </div>
                    <div v-if="!room.archived_at" class="flex gap-1">
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            :aria-label="`Edit ${room.name}`"
                            @click="openEditor($event, room)"
                        >
                            <Pencil />
                            Edit
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            :aria-label="`Archive ${room.name}`"
                            @click="confirmArchive($event, room)"
                        >
                            <Archive />
                            Archive
                        </Button>
                    </div>
                </li>
            </ul>
            <p v-else class="px-4 py-6 text-sm text-muted-foreground">
                {{
                    props.filters.search
                        ? 'No areas match your search.'
                        : `No ${props.filters.status === 'all' ? '' : props.filters.status + ' '}areas yet.`
                }}
            </p>
        </Card>

        <nav
            v-if="rooms.last_page > 1 || rooms.prev_page_url"
            aria-label="Areas pagination"
            class="flex flex-wrap items-center justify-between gap-2"
        >
            <Button
                type="button"
                variant="outline"
                :disabled="!rooms.prev_page_url || loading"
                @click="rooms.prev_page_url && loadRooms(rooms.prev_page_url)"
            >
                Previous
            </Button>
            <span class="text-sm text-muted-foreground"
                >Page {{ rooms.current_page }} of {{ rooms.last_page }}</span
            >
            <Button
                type="button"
                variant="outline"
                :disabled="!rooms.next_page_url || loading"
                @click="rooms.next_page_url && loadRooms(rooms.next_page_url)"
            >
                Next
            </Button>
        </nav>

        <Dialog v-model:open="editorOpen">
            <DialogContent @close-auto-focus="restoreFocus">
                <DialogHeader>
                    <DialogTitle>{{
                        editingRoom ? 'Edit area' : 'Add area'
                    }}</DialogTitle>
                    <DialogDescription
                        >Enter a name such as Kitchen or Back
                        patio.</DialogDescription
                    >
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="saveRoom">
                    <div class="grid gap-2">
                        <Label for="room-name">Name</Label>
                        <Input
                            id="room-name"
                            v-model="roomForm.name"
                            required
                            maxlength="255"
                            :aria-invalid="!!roomForm.errors.name"
                            :aria-describedby="
                                roomForm.errors.name
                                    ? 'room-name-error'
                                    : undefined
                            "
                        />
                        <InputError
                            id="room-name-error"
                            role="alert"
                            :message="roomForm.errors.name"
                        />
                    </div>
                    <DialogFooter>
                        <DialogClose as-child>
                            <Button type="button" variant="outline"
                                >Cancel</Button
                            >
                        </DialogClose>
                        <Button type="submit" :disabled="roomForm.processing">
                            {{ roomForm.processing ? 'Saving…' : 'Save area' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="archiveOpen">
            <DialogContent @close-auto-focus="restoreFocus">
                <DialogHeader>
                    <DialogTitle>Archive area?</DialogTitle>
                    <DialogDescription class="wrap-anywhere">
                        {{ archivingRoom?.name }} will remain on existing
                        records and disappear from choices for new records.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="archiveForm.processing"
                        @click="archiveRoom"
                    >
                        {{
                            archiveForm.processing
                                ? 'Archiving…'
                                : 'Archive area'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
