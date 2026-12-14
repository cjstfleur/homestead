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

export type PropertyMember = {
    id: number;
    name: string;
    email: string;
    role: PropertyRole;
    is_current_user: boolean;
};
