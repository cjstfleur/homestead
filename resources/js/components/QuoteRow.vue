<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { show } from '@/routes/properties/projects/quotes';
import type { QuoteSummary } from '@/types/quote';

const props = withDefaults(
    defineProps<{
        propertyId: number;
        quote: QuoteSummary;
        showProject?: boolean;
        showContractor?: boolean;
    }>(),
    { showProject: false, showContractor: true },
);

const context = computed(() =>
    [
        props.showContractor
            ? props.quote.contractor.name +
              (props.quote.contractor.archived ? ' (archived)' : '')
            : null,
        props.showProject
            ? props.quote.project.title +
              (props.quote.project.archived ? ' (archived)' : '')
            : null,
    ]
        .filter(Boolean)
        .join(' · '),
);
</script>

<template>
    <div class="grid min-w-0 gap-1">
        <Link
            :href="show([propertyId, quote.project_id, quote.id])"
            class="w-fit max-w-full rounded-sm font-medium wrap-anywhere underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            {{ quote.title }}
        </Link>
        <p v-if="context" class="text-sm wrap-anywhere text-muted-foreground">
            {{ context }}
        </p>
        <p class="text-sm">
            <template v-if="quote.amount !== null"
                ><span class="font-medium tabular-nums"
                    >{{ quote.currency }} {{ quote.amount }}</span
                >
                <span class="text-muted-foreground">
                    · version {{ quote.version }}</span
                ></template
            >
            <span v-else class="text-muted-foreground">No price yet</span>
            <span v-if="quote.requested_on" class="text-muted-foreground">
                · requested
                <time :datetime="quote.requested_on">{{
                    quote.requested_on
                }}</time></span
            >
        </p>
        <div class="flex flex-wrap gap-1">
            <Badge variant="secondary">{{ quote.status_label }}</Badge>
            <Badge v-if="quote.expiry === 'expired'" variant="outline"
                >Expired {{ quote.expires_on }}</Badge
            >
            <Badge v-else-if="quote.expiry === 'expiring'" variant="outline"
                >Expires {{ quote.expires_on }}</Badge
            >
        </div>
    </div>
</template>
