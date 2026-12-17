<?php

namespace App\Actions;

use App\Http\Requests\DocumentRequest;
use App\Models\Attachment;
use App\Models\Contractor;
use App\Models\Quote;
use App\Models\QuoteVersion;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Describes documents for the pages of the records they belong to, with what
 * the current request may still change.
 *
 * Quote documents follow the quote's history. Request documents stay with the
 * quote when prices arrive. Each version keeps its own originals: only the
 * current version takes new documents, and only a current version that has not
 * been accepted lets them be removed, so earlier and accepted versions keep the
 * files they were recorded with.
 *
 * @phpstan-type DocumentSummary array{
 *     id: int, name: string, mime_type: string, size: int,
 *     uploaded_by: ?string, uploaded_at: ?string, previewable: bool
 * }
 * @phpstan-type DocumentUploadLimits array{extensions: list<string>, max_kilobytes: int, max_label: string}
 * @phpstan-type RequestDocuments array{documents: list<DocumentSummary>, can_upload: bool, can_remove: bool}
 * @phpstan-type VersionDocuments array{
 *     id: int, version: int, documents: list<DocumentSummary>, can_upload: bool, can_remove: bool,
 *     kept: 'earlier'|'accepted'|null
 * }
 * @phpstan-type QuoteDocuments array{request: RequestDocuments, version: ?VersionDocuments, upload: DocumentUploadLimits}
 * @phpstan-type ContractorDocuments array{documents: list<DocumentSummary>, can_manage: bool, upload: DocumentUploadLimits}
 */
class DescribeDocuments
{
    /** @return DocumentSummary */
    public static function summary(Attachment $attachment): array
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

    /** @return DocumentUploadLimits */
    public static function uploadLimits(): array
    {
        $maxKilobytes = DocumentRequest::maxKilobytes();

        return [
            'extensions' => DocumentRequest::extensions(),
            'max_kilobytes' => $maxKilobytes,
            'max_label' => DocumentRequest::formatKilobytes($maxKilobytes),
        ];
    }

    /** @return ContractorDocuments */
    public function forContractor(Contractor $contractor): array
    {
        return [
            'documents' => $this->list($contractor->attachments()->where('property_id', $contractor->property_id)),
            'can_manage' => $contractor->archived_at === null,
            'upload' => self::uploadLimits(),
        ];
    }

    /**
     * @param  QuoteVersion|null  $version  The version shown on the page; null when the quote has no price yet.
     * @return QuoteDocuments
     */
    public function forQuote(Quote $quote, ?QuoteVersion $version): array
    {
        $active = $quote->project->archived_at === null;
        $documents = fn () => $quote->attachments()->where('property_id', $quote->property_id);
        $current = $version !== null && $version->id === $quote->current_version_id;
        $accepted = $version !== null && $quote->acceptances()->where('quote_version_id', $version->id)->exists();

        return [
            'request' => [
                'documents' => $this->list($documents()->whereNull('quote_version_id')),
                'can_upload' => $active,
                'can_remove' => $active,
            ],
            'version' => $version === null ? null : [
                'id' => $version->id,
                'version' => $version->version,
                'documents' => $this->list($documents()->where('quote_version_id', $version->id)),
                'can_upload' => $active && $current,
                'can_remove' => $active && $current && ! $accepted,
                'kept' => match (true) {
                    ! $current => 'earlier',
                    $accepted => 'accepted',
                    default => null,
                },
            ],
            'upload' => self::uploadLimits(),
        ];
    }

    /**
     * @param  HasMany<Attachment, *>  $query
     * @return list<DocumentSummary>
     */
    private function list(HasMany $query): array
    {
        return array_values($query->with('uploader:id,name')->oldest()->orderBy('id')->get()
            ->map(fn (Attachment $attachment): array => self::summary($attachment))->all());
    }
}
