<?php

namespace App\Http\Controllers;

use App\Actions\DocumentFiles;
use App\Http\Requests\DocumentRequest;
use App\Models\Attachment;
use App\Models\Contractor;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * License, insurance and other credential documents on a contractor's profile.
 * Archived profiles are read-only; their documents stay available.
 */
class ContractorDocumentController extends Controller
{
    public function __construct(private DocumentFiles $files) {}

    public function store(DocumentRequest $request, Property $property, Contractor $contractor): RedirectResponse
    {
        $this->ensureActive($contractor);

        /** @var UploadedFile $file */
        $file = $request->file('document');

        $this->files->store($file, $request->user(), function () use ($property, $contractor): array {
            $current = $property->contractors()->whereKey($contractor->id)->lockForUpdate()->firstOrFail();
            $this->ensureActive($current);

            return ['property_id' => $property->id, 'contractor_id' => $current->id];
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Document uploaded.')]);

        return to_route('properties.contractors.show', [$property, $contractor]);
    }

    public function destroy(Property $property, Contractor $contractor, Attachment $attachment): RedirectResponse
    {
        $this->files->remove(function () use ($property, $contractor, $attachment): ?Attachment {
            $current = $property->contractors()->whereKey($contractor->id)->lockForUpdate()->firstOrFail();
            $this->ensureActive($current);

            return $current->attachments()->whereKey($attachment->id)->lockForUpdate()->first();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Document removed.')]);

        return to_route('properties.contractors.show', [$property, $contractor]);
    }

    private function ensureActive(Contractor $contractor): void
    {
        if ($contractor->archived_at !== null) {
            throw ValidationException::withMessages(['document' => __('This contractor has been archived. The profile is read-only.')]);
        }
    }
}
