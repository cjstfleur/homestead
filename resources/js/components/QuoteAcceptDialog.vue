<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { CircleCheck, TriangleAlert } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { show as projectShow } from '@/routes/properties/projects';
import { store } from '@/routes/properties/projects/quotes/versions/acceptances';
import type { CommitmentVersion, WorkPackageSummary } from '@/types/quote';

const props = defineProps<{
    propertyId: number;
    projectId: number;
    quoteId: number;
    contractor: string;
    version: CommitmentVersion & { expires_on: string | null };
    packages: WorkPackageSummary[];
    expired: boolean;
}>();

const NEW_PACKAGE = 'new';

const open = ref(false);
const choice = ref(NEW_PACKAGE);
const form = useForm({
    work_package_id: null as number | null,
    work_package_name: '',
    replaces_acceptance_id: null as number | null,
});

/** The package this quote already commits, so accepting a revision defaults to it. */
const committedPackage = computed(() =>
    props.packages.find(
        ({ commitment }) => commitment?.quote.id === props.quoteId,
    ),
);
const selected = computed(() =>
    choice.value === NEW_PACKAGE
        ? null
        : (props.packages.find(({ id }) => String(id) === choice.value) ??
          null),
);
const overlap = computed(() => selected.value?.commitment ?? null);
/** Errors about the version or the confirmed commitment, rather than a field. */
const generalError = computed(() => {
    const errors: Partial<Record<string, string>> = form.errors;

    return errors.replaces_acceptance_id ?? errors.version;
});

watch(open, (value) => {
    if (!value) {
        return;
    }

    choice.value = committedPackage.value
        ? String(committedPackage.value.id)
        : NEW_PACKAGE;
    form.reset();
    form.clearErrors();
});

watch(
    () => props.packages,
    (packages) => {
        if (
            choice.value !== NEW_PACKAGE &&
            !packages.some(({ id }) => String(id) === choice.value)
        ) {
            choice.value = NEW_PACKAGE;
        }
    },
);

function formatTimestamp(timestamp: string): string {
    return new Date(timestamp).toLocaleString();
}

function onHttpException({ status }: { status: number }) {
    if (status === 403 || status === 404) {
        toast.error('This quote or version is no longer available.');
        router.visit(
            projectShow([props.propertyId, props.projectId], {
                query: { tab: 'quotes' },
            }),
        );
    } else {
        toast.error('The request failed. Try again.');
    }

    return false;
}

function onNetworkError() {
    toast.error('The request failed. Check your connection and try again.');

    return false;
}

function accept() {
    form.work_package_id = selected.value?.id ?? null;
    form.replaces_acceptance_id = overlap.value?.acceptance_id ?? null;

    if (selected.value) {
        form.work_package_name = '';
    }

    form.submit(
        store([
            props.propertyId,
            props.projectId,
            props.quoteId,
            props.version.id,
        ]),
        {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
            onHttpException,
            onNetworkError,
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <Button type="button">
                <CircleCheck />
                Accept version {{ version.version }}
            </Button>
        </DialogTrigger>
        <DialogContent class="max-h-[calc(100dvh-2rem)] overflow-y-auto">
            <DialogHeader>
                <DialogTitle>Accept version {{ version.version }}?</DialogTitle>
                <DialogDescription>
                    This records your acceptance of {{ contractor }}’s
                    <span class="tabular-nums"
                        >{{ version.currency }} {{ version.amount }}</span
                    >
                    estimate for a work package, with the current date and time.
                    It is a commitment, not a payment. A later revision needs
                    its own acceptance.
                </DialogDescription>
            </DialogHeader>
            <form class="grid gap-4" @submit.prevent="accept">
                <Alert v-if="generalError" variant="destructive">
                    <TriangleAlert />
                    <AlertTitle
                        >Version {{ version.version }} was not
                        accepted</AlertTitle
                    >
                    <AlertDescription>
                        <p>{{ generalError }}</p>
                    </AlertDescription>
                </Alert>
                <Alert v-if="expired">
                    <TriangleAlert />
                    <AlertTitle
                        >This estimate’s validity date has passed</AlertTitle
                    >
                    <AlertDescription>
                        <p>
                            It was valid until
                            <time
                                v-if="version.expires_on"
                                :datetime="version.expires_on"
                                >{{ version.expires_on }}</time
                            >. Accept it only if the contractor still honours
                            this price.
                        </p>
                    </AlertDescription>
                </Alert>
                <div class="grid gap-2">
                    <Label for="accept-work-package">Work package</Label>
                    <Select v-model="choice">
                        <SelectTrigger
                            id="accept-work-package"
                            class="w-full"
                            :aria-invalid="!!form.errors.work_package_id"
                            :aria-describedby="
                                form.errors.work_package_id
                                    ? 'accept-work-package-error'
                                    : 'accept-work-package-hint'
                            "
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="option in packages"
                                :key="option.id"
                                :value="String(option.id)"
                            >
                                {{ option.name
                                }}{{
                                    option.commitment
                                        ? ` (committed: ${option.commitment.version.currency} ${option.commitment.version.amount})`
                                        : ''
                                }}
                            </SelectItem>
                            <SelectItem :value="NEW_PACKAGE"
                                >New work package…</SelectItem
                            >
                        </SelectContent>
                    </Select>
                    <p
                        id="accept-work-package-hint"
                        class="text-sm text-muted-foreground"
                    >
                        Choose the part of the project this estimate covers.
                        Each work package has one current commitment.
                    </p>
                    <InputError
                        id="accept-work-package-error"
                        role="alert"
                        :message="form.errors.work_package_id"
                    />
                </div>
                <div v-if="choice === NEW_PACKAGE" class="grid gap-2">
                    <Label for="accept-work-package-name"
                        >New work package name</Label
                    >
                    <Input
                        id="accept-work-package-name"
                        v-model="form.work_package_name"
                        required
                        maxlength="120"
                        placeholder="For example, Tiling"
                        :aria-invalid="!!form.errors.work_package_name"
                        :aria-describedby="
                            form.errors.work_package_name
                                ? 'accept-work-package-name-error'
                                : undefined
                        "
                    />
                    <InputError
                        id="accept-work-package-name-error"
                        role="alert"
                        :message="form.errors.work_package_name"
                    />
                </div>
                <Alert v-if="selected && overlap">
                    <TriangleAlert />
                    <AlertTitle
                        >{{ selected.name }} already has a
                        commitment</AlertTitle
                    >
                    <AlertDescription>
                        <p>
                            <template v-if="overlap.quote.id === quoteId"
                                >It is version {{ overlap.version.version }} of
                                this quote</template
                            ><template v-else
                                >{{ overlap.quote.contractor }}, “{{
                                    overlap.quote.title
                                }}”, version
                                {{ overlap.version.version }}</template
                            >:
                            <span class="tabular-nums"
                                >{{ overlap.version.currency }}
                                {{ overlap.version.amount }}</span
                            >, accepted
                            <time :datetime="overlap.accepted_at">{{
                                formatTimestamp(overlap.accepted_at)
                            }}</time
                            >.
                        </p>
                        <p>
                            Accepting replaces it as this work package’s
                            commitment. The earlier acceptance stays in the
                            history. Cancel to keep it.
                        </p>
                    </AlertDescription>
                </Alert>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="form.processing">
                        <template v-if="form.processing">Accepting…</template>
                        <template v-else-if="overlap"
                            >Replace and accept</template
                        >
                        <template v-else
                            >Accept version {{ version.version }}</template
                        >
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
