export type PropertyRole = 'owner' | 'member';

export type Property = {
    id: number;
    name: string;
    address: string | null;
    timezone: string;
    currency: string;
    archived_at: string | null;
    role: PropertyRole;
};

export type CurrencyOption = {
    value: string;
    label: string;
};

export type WorkspaceProperty = Pick<Property, 'id' | 'name'>;

export type Workspace = {
    currentProperty: WorkspaceProperty | null;
    properties: WorkspaceProperty[];
};
