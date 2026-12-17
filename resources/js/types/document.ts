export type DocumentSummary = {
    id: number;
    name: string;
    mime_type: string;
    size: number;
    uploaded_by: string | null;
    uploaded_at: string | null;
    previewable: boolean;
};

export type DocumentUploadLimits = {
    extensions: string[];
    max_kilobytes: number;
    max_label: string;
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
    upload: DocumentUploadLimits;
};

export type ContractorDocuments = {
    documents: DocumentSummary[];
    can_manage: boolean;
    upload: DocumentUploadLimits;
};

export type QuoteDocuments = {
    request: {
        documents: DocumentSummary[];
        can_upload: boolean;
        can_remove: boolean;
    };
    version: {
        id: number;
        version: number;
        documents: DocumentSummary[];
        can_upload: boolean;
        can_remove: boolean;
        /** Why the version's documents can no longer be removed. */
        kept: 'earlier' | 'accepted' | null;
    } | null;
    upload: DocumentUploadLimits;
};

export type DocumentOwner = {
    type: 'project' | 'contractor' | 'quote';
    id: number;
    title: string;
    archived: boolean;
    project_id: number | null;
    project_title: string | null;
    version_id: number | null;
    version: number | null;
};

export type PropertyDocument = DocumentSummary & { owner: DocumentOwner };

export type PropertyDocumentListData = {
    documents: {
        data: PropertyDocument[];
        total: number;
        current_page: number;
        last_page: number;
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    filters: {
        search: string;
        type: 'all' | 'project' | 'contractor' | 'quote';
        sort: 'newest' | 'oldest' | 'name';
    };
};
