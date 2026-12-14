<?php

namespace App\Actions;

use App\Concerns\SearchesLiteralText;
use App\Http\Requests\ProjectDocumentRequest;
use App\Models\Attachment;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @phpstan-type DocumentSummary array{
 *     id: int, name: string, mime_type: string, size: int,
 *     uploaded_by: ?string, uploaded_at: ?string, previewable: bool
 * }
 * @phpstan-type DocumentList array{
 *     documents: LengthAwarePaginator<int, DocumentSummary>,
 *     filters: array{search: string, sort: string},
 *     upload: array{extensions: list<string>, max_kilobytes: int, max_label: string}
 * }
 */
class ListProjectDocuments
{
    use SearchesLiteralText;

    /** @return DocumentList */
    public function __invoke(Request $request, Project $project): array
    {
        $sort = match ($request->query('sort')) {
            'oldest' => 'oldest',
            'name' => 'name',
            default => 'newest',
        };
        $filters = ['search' => $this->searchText($request), 'sort' => $sort];
        $query = $project->attachments()->where('property_id', $project->property_id)->with('uploader:id,name');

        $this->filterLiteralText($query->getQuery(), 'original_name', $filters['search']);

        match ($sort) {
            'oldest' => $query->oldest()->orderBy('id'),
            'name' => $query->orderByRaw('lower(original_name) asc')->orderBy('id'),
            'newest' => $query->latest()->orderByDesc('id'),
        };

        $maxKilobytes = ProjectDocumentRequest::maxKilobytes();

        return [
            'documents' => $query->paginate(15)->appends(['tab' => 'documents', ...$filters])->through($this->summary(...)),
            'filters' => $filters,
            'upload' => [
                'extensions' => ProjectDocumentRequest::extensions(),
                'max_kilobytes' => $maxKilobytes,
                'max_label' => ProjectDocumentRequest::formatKilobytes($maxKilobytes),
            ],
        ];
    }

    /** @return DocumentSummary */
    private function summary(Attachment $attachment): array
    {
        return [
            'id' => $attachment->id,
            'name' => $attachment->original_name,
            'mime_type' => $attachment->mime_type,
            'size' => $attachment->size,
            'uploaded_by' => $attachment->uploader?->name,
            'uploaded_at' => $attachment->created_at?->toIso8601String(),
            'previewable' => $attachment->isPreviewable(),
        ];
    }
}
