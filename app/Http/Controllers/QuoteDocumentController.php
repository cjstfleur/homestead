<?php

namespace App\Http\Controllers;

use App\Actions\DocumentFiles;
use App\Http\Requests\DocumentRequest;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Request documents of a quote and the original documents of its versions.
 *
 * Request documents stay with the quote when its first price arrives. A
 * version's originals are kept with that version: documents can be added to or
 * removed from a version only while it is current and not accepted. Earlier and
 * accepted versions keep exactly the files they had, so an accepted estimate
 * stays locked as it was accepted.
 */
class QuoteDocumentController extends Controller
{
    public function __construct(private DocumentFiles $files) {}

    public function store(DocumentRequest $request, Property $property, Project $project, Quote $quote): RedirectResponse
    {
        $this->ensureActive($project);

        /** @var UploadedFile $file */
        $file = $request->file('document');

        $this->files->store($file, $request->user(), function () use ($property, $project, $quote): array {
            $current = $this->lockQuote($property, $project, $quote);

            return ['property_id' => $property->id, 'quote_id' => $current->id];
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Document uploaded.')]);

        return to_route('properties.projects.quotes.show', [$property, $project, $quote]);
    }

    public function storeForVersion(DocumentRequest $request, Property $property, Project $project, Quote $quote, QuoteVersion $version): RedirectResponse
    {
        $this->ensureActive($project);
        $this->ensureCurrent($quote, $version);
        $this->ensureNotAccepted($quote, $version);

        /** @var UploadedFile $file */
        $file = $request->file('document');

        $this->files->store($file, $request->user(), function () use ($property, $project, $quote, $version): array {
            $current = $this->lockQuote($property, $project, $quote);
            $this->ensureCurrent($current, $version);
            $this->ensureNotAccepted($current, $version);

            return ['property_id' => $property->id, 'quote_id' => $current->id, 'quote_version_id' => $version->id];
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Document added to version :version.', ['version' => $version->version])]);

        return to_route('properties.projects.quotes.show', [$property, $project, $quote]);
    }

    public function destroy(Property $property, Project $project, Quote $quote, Attachment $attachment): RedirectResponse
    {
        $this->files->remove(function () use ($property, $project, $quote, $attachment): ?Attachment {
            $current = $this->lockQuote($property, $project, $quote);
            $document = $current->attachments()->whereKey($attachment->id)->lockForUpdate()->first();
            $version = $document?->quoteVersion;

            if ($version !== null) {
                $this->ensureCurrent($current, $version);
                $this->ensureNotAccepted($current, $version);
            }

            return $document;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Document removed.')]);

        return to_route('properties.projects.quotes.show', [$property, $project, $quote]);
    }

    /**
     * Lock the quote, after its project, so revisions and acceptances cannot change it meanwhile.
     */
    private function lockQuote(Property $property, Project $project, Quote $quote): Quote
    {
        $currentProject = $property->projects()->whereKey($project->id)->lockForUpdate()->firstOrFail();
        $this->ensureActive($currentProject);

        return $currentProject->quotes()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
    }

    private function ensureActive(Project $project): void
    {
        if ($project->archived_at !== null) {
            throw ValidationException::withMessages(['document' => __('This project has been archived. Its quotes are read-only.')]);
        }
    }

    /**
     * An accepted version is locked, so its documents stay exactly as they were.
     * Call under the quote lock, which acceptances also take.
     */
    private function ensureNotAccepted(Quote $quote, QuoteVersion $version): void
    {
        if ($quote->acceptances()->where('quote_version_id', $version->id)->exists()) {
            throw ValidationException::withMessages(['document' => __('Version :version has been accepted, so its documents are kept as recorded. Record a revision to add documents.', ['version' => $version->version])]);
        }
    }

    private function ensureCurrent(Quote $quote, QuoteVersion $version): void
    {
        if ($version->id === $quote->current_version_id) {
            return;
        }

        $current = $quote->currentVersion()->value('version');

        throw ValidationException::withMessages(['document' => __('Version :version is no longer the current estimate. Documents of earlier versions are kept as recorded; add new documents to version :current.', ['version' => $version->version, 'current' => $current])]);
    }
}
