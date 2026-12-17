<?php

namespace App\Http\Controllers;

use App\Actions\DocumentFiles;
use App\Http\Requests\DocumentRequest;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectDocumentController extends Controller
{
    public function __construct(private DocumentFiles $files) {}

    public function store(DocumentRequest $request, Property $property, Project $project): RedirectResponse
    {
        $this->ensureActive($project);

        /** @var UploadedFile $file */
        $file = $request->file('document');

        $this->files->store($file, $request->user(), function () use ($property, $project): array {
            $current = $property->projects()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $this->ensureActive($current);

            return ['property_id' => $property->id, 'project_id' => $current->id];
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Document uploaded.')]);

        return to_route('properties.projects.show', [$property, $project, 'tab' => 'documents']);
    }

    public function download(Property $property, Project $project, Attachment $attachment): StreamedResponse
    {
        return $this->files->response($attachment);
    }

    public function preview(Property $property, Project $project, Attachment $attachment): StreamedResponse
    {
        return $this->files->response($attachment, preview: true);
    }

    public function destroy(Property $property, Project $project, Attachment $attachment): RedirectResponse
    {
        $this->files->remove(function () use ($property, $project, $attachment): ?Attachment {
            $current = $property->projects()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $this->ensureActive($current);

            return $current->attachments()->whereKey($attachment->id)->lockForUpdate()->first();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Document removed.')]);

        return to_route('properties.projects.show', [$property, $project, 'tab' => 'documents']);
    }

    private function ensureActive(Project $project): void
    {
        if ($project->archived_at !== null) {
            throw ValidationException::withMessages(['document' => __('This project has been archived.')]);
        }
    }
}
