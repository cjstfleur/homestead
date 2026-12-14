export type ProjectOption = {
    value: string;
    label: string;
};

export type ProjectRoom = {
    id: number;
    name: string;
    archived: boolean;
};

export type ProjectSummary = {
    id: number;
    title: string;
    status: string;
    status_label: string;
    priority: string;
    priority_label: string;
    budget: string | null;
    currency: string;
    archived: boolean;
    room: ProjectRoom | null;
};

export type ProjectDetail = ProjectSummary & {
    scope: string | null;
    notes: string | null;
    target_start_date: string | null;
    target_end_date: string | null;
};
