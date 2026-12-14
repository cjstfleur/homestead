export type DocumentSummary = {
    id: number;
    name: string;
    mime_type: string;
    size: number;
    uploaded_by: string | null;
    uploaded_at: string | null;
    previewable: boolean;
};

export type DocumentListData = {
    documents: {
        data: DocumentSummary[];
        total: number;
        current_page: number;
        last_page: number;
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    filters: { search: string; sort: 'newest' | 'oldest' | 'name' };
    upload: { extensions: string[]; max_kilobytes: number; max_label: string };
};
