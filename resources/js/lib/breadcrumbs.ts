import PropertyController from '@/actions/App/Http/Controllers/PropertyController';
import { index } from '@/routes/properties';
import type { BreadcrumbItem, WorkspaceProperty } from '@/types';

/**
 * Breadcrumbs for a page of a property: Properties > property name > trail.
 *
 * Module pages add their own items, for example
 * `propertyBreadcrumbs(property, { title: 'Rooms', href: rooms(property.id) })`.
 */
export function propertyBreadcrumbs(
    property: WorkspaceProperty,
    ...trail: BreadcrumbItem[]
): BreadcrumbItem[] {
    return [
        { title: 'Properties', href: index() },
        { title: property.name, href: PropertyController.show(property.id) },
        ...trail,
    ];
}
