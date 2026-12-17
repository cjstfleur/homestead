<?php

namespace App\Actions;

use App\Concerns\SearchesLiteralText;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @phpstan-import-type DocumentSummary from DescribeDocuments
 * @phpstan-import-type DocumentUploadLimits from DescribeDocuments
 *
 * @phpstan-type DocumentList array{
 *     documents: LengthAwarePaginator<int, DocumentSummary>,
 *     filters: array{search: string, sort: string},
 *     upload: DocumentUploadLimits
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

        return [
            'documents' => $query->paginate(15)->appends(['tab' => 'documents', ...$filters])->through(DescribeDocuments::summary(...)),
            'filters' => $filters,
            'upload' => DescribeDocuments::uploadLimits(),
        ];
    }
}
