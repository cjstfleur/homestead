<?php

namespace App\Actions;

use App\Concerns\SearchesLiteralText;
use App\Models\Attachment;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use LogicException;

/**
 * Every document of one property, with the record it belongs to: its owner
 * type is project, contractor or quote.
 *
 * @phpstan-type DocumentOwner array{
 *     type: string, id: int, title: string, archived: bool,
 *     project_id: ?int, project_title: ?string, version_id: ?int, version: ?int
 * }
 * @phpstan-type PropertyDocument array{
 *     id: int, name: string, mime_type: string, size: int,
 *     uploaded_by: ?string, uploaded_at: ?string, previewable: bool, owner: DocumentOwner
 * }
 * @phpstan-type PropertyDocumentList array{
 *     documents: LengthAwarePaginator<int, PropertyDocument>,
 *     filters: array{search: string, type: string, sort: string}
 * }
 */
class ListPropertyDocuments
{
    use SearchesLiteralText;

    /** @return PropertyDocumentList */
    public function __invoke(Request $request, Property $property): array
    {
        $type = match ($request->query('type')) {
            'project' => 'project',
            'contractor' => 'contractor',
            'quote' => 'quote',
            default => 'all',
        };
        $sort = match ($request->query('sort')) {
            'oldest' => 'oldest',
            'name' => 'name',
            default => 'newest',
        };
        $filters = ['search' => $this->searchText($request), 'type' => $type, 'sort' => $sort];
        $query = $property->attachments()->with([
            'uploader:id,name',
            'project:id,title,archived_at',
            'contractor:id,business_name,archived_at',
            'quote:id,project_id,title',
            'quote.project:id,title,archived_at',
            'quoteVersion:id,version',
        ]);

        $this->filterLiteralText($query->getQuery(), 'original_name', $filters['search']);

        match ($type) {
            'project' => $query->whereNotNull('project_id'),
            'contractor' => $query->whereNotNull('contractor_id'),
            'quote' => $query->whereNotNull('quote_id'),
            'all' => null,
        };

        $fold = $this->caseFoldFunction($property->getConnection());

        match ($sort) {
            'oldest' => $query->oldest()->orderBy('id'),
            'name' => $query->orderByRaw("$fold(original_name) asc")->orderBy('id'),
            'newest' => $query->latest()->orderByDesc('id'),
        };

        return [
            'documents' => $query->paginate(15)->appends($filters)->through($this->item(...)),
            'filters' => $filters,
        ];
    }

    /** @return PropertyDocument */
    private function item(Attachment $attachment): array
    {
        return [...DescribeDocuments::summary($attachment), 'owner' => $this->owner($attachment)];
    }

    /** @return DocumentOwner */
    private function owner(Attachment $attachment): array
    {
        $none = ['project_id' => null, 'project_title' => null, 'version_id' => null, 'version' => null];

        if ($attachment->contractor !== null) {
            return [
                ...$none,
                'type' => 'contractor',
                'id' => $attachment->contractor->id,
                'title' => $attachment->contractor->business_name,
                'archived' => $attachment->contractor->archived_at !== null,
            ];
        }

        if ($attachment->quote !== null) {
            return [
                'type' => 'quote',
                'id' => $attachment->quote->id,
                'title' => $attachment->quote->title,
                'archived' => $attachment->quote->project->archived_at !== null,
                'project_id' => $attachment->quote->project_id,
                'project_title' => $attachment->quote->project->title,
                'version_id' => $attachment->quoteVersion?->id,
                'version' => $attachment->quoteVersion?->version,
            ];
        }

        $project = $attachment->project;

        if ($project === null) {
            throw new LogicException('A document belongs to exactly one project, contractor or quote.');
        }

        return [
            ...$none,
            'type' => 'project',
            'id' => $project->id,
            'title' => $project->title,
            'archived' => $project->archived_at !== null,
        ];
    }
}
