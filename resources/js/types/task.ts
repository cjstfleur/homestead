export type TaskOption = { value: string; label: string };

export type TaskSummary = {
    id: number;
    title: string;
    status: 'todo' | 'in_progress' | 'completed' | 'cancelled';
    status_label: string;
    priority_label: string | null;
    due_date: string | null;
    overdue: boolean;
    project: string | null;
    project_archived: boolean;
    room: string | null;
    room_archived: boolean;
    assignee: string | null;
};

export type TaskListData = {
    tasks: {
        data: TaskSummary[];
        current_page: number;
        last_page: number;
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    filters: Record<
        'search' | 'status' | 'project' | 'room' | 'priority' | 'due' | 'sort',
        string
    >;
    projects: TaskOption[];
    rooms: TaskOption[];
    statuses: TaskOption[];
    priorities: TaskOption[];
};
