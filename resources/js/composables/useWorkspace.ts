import { usePage } from '@inertiajs/vue3';
import type { ComputedRef } from 'vue';
import { computed } from 'vue';
import type { WorkspaceProperty } from '@/types';

export type UseWorkspaceReturn = {
    properties: ComputedRef<WorkspaceProperty[]>;
    currentProperty: ComputedRef<WorkspaceProperty | null>;
};

/**
 * The active properties of the user and the current one, as shared by the server.
 */
export function useWorkspace(): UseWorkspaceReturn {
    const page = usePage();

    return {
        properties: computed(() => page.props.workspace?.properties ?? []),
        currentProperty: computed(
            () => page.props.workspace?.currentProperty ?? null,
        ),
    };
}
