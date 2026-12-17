import type { DocumentSummary } from '@/types/document';

const dateFormat = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

export function formatDocumentSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const units = ['KB', 'MB', 'GB'];
    let size = bytes / 1024;
    let unit = 0;

    while (size >= 1024 && unit < units.length - 1) {
        size /= 1024;
        unit++;
    }

    return `${size.toFixed(size < 10 ? 1 : 0)} ${units[unit]}`;
}

export function documentFileType(document: DocumentSummary): string {
    const extension = document.name.split('.').pop();

    return extension ? extension.toUpperCase() : document.mime_type;
}

export function formatUploadedAt(timestamp: string): string {
    return dateFormat.format(new Date(timestamp));
}

/** The file type, size and uploader, as shown under a document's name. */
export function documentDetails(document: DocumentSummary): string {
    return [
        documentFileType(document),
        formatDocumentSize(document.size),
        document.uploaded_by ?? 'Former member',
    ].join(' · ');
}
