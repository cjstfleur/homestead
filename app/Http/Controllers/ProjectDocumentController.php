<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectDocumentRequest;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\Property;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProjectDocumentController extends Controller
{
    /**
     * Headers that stop browsers from sniffing, framing or caching a document.
     * object-src allows the browser's PDF viewer to embed the same-origin document.
     *
     * @var array<string, string>
     */
    private const array HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Cache-Control' => 'private, no-store',
        'Content-Security-Policy' => "default-src 'none'; object-src 'self'; img-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'",
    ];

    public function store(ProjectDocumentRequest $request, Property $property, Project $project): RedirectResponse
    {
        $this->ensureActive($project);

        /** @var UploadedFile $file */
        $file = $request->file('document');
        $disk = (string) config('attachments.disk');
        $name = Str::random(40);
        $key = 'attachments/'.$name;
        $metadata = [
            'original_name' => $this->originalName($file),
            'mime_type' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
        ];

        if (Storage::disk($disk)->putFileAs('attachments', $file, $name) === false) {
            throw ValidationException::withMessages(['document' => __('The document could not be saved. Try again.')]);
        }

        try {
            DB::transaction(function () use ($request, $property, $project, $disk, $key, $metadata): void {
                $current = $property->projects()->whereKey($project->id)->lockForUpdate()->firstOrFail();
                $this->ensureActive($current);

                (new Attachment)->forceFill([
                    ...$metadata,
                    'property_id' => $property->id,
                    'project_id' => $current->id,
                    'uploaded_by_id' => $request->user()?->id,
                    'disk' => $disk,
                    'storage_key' => $key,
                ])->save();
            });
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($key);

            throw $exception;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Document uploaded.')]);

        return to_route('properties.projects.show', [$property, $project, 'tab' => 'documents']);
    }

    public function download(Property $property, Project $project, Attachment $attachment): StreamedResponse
    {
        return $this->stream($attachment, 'attachment');
    }

    public function preview(Property $property, Project $project, Attachment $attachment): StreamedResponse
    {
        return $this->stream($attachment, $attachment->isPreviewable() ? 'inline' : 'attachment');
    }

    public function destroy(Property $property, Project $project, Attachment $attachment): RedirectResponse
    {
        $removed = DB::transaction(function () use ($property, $project, $attachment): ?Attachment {
            $current = $property->projects()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $this->ensureActive($current);

            $document = $current->attachments()->whereKey($attachment->id)->lockForUpdate()->first();
            $document?->delete();

            return $document;
        });

        if ($removed !== null) {
            $this->deleteFile($removed);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Document removed.')]);

        return to_route('properties.projects.show', [$property, $project, 'tab' => 'documents']);
    }

    private function stream(Attachment $attachment, string $disposition): StreamedResponse
    {
        $disk = Storage::disk($attachment->disk);

        abort_unless($disk->exists($attachment->storage_key), 404);

        return $disk->response($attachment->storage_key, $attachment->original_name, [
            ...self::HEADERS,
            'Content-Type' => $disposition === 'inline' ? $attachment->mime_type : 'application/octet-stream',
        ], $disposition);
    }

    private function ensureActive(Project $project): void
    {
        if ($project->archived_at !== null) {
            throw ValidationException::withMessages(['document' => __('This project has been archived.')]);
        }
    }

    /**
     * Keep the uploaded name readable while removing control and invisible formatting
     * characters, such as direction overrides that disguise an extension, and limiting its length.
     */
    private function originalName(UploadedFile $file): string
    {
        $name = trim((string) preg_replace('/[\p{Cc}\p{Cf}]/u', '', $file->getClientOriginalName()));
        $extension = strtolower($file->getClientOriginalExtension());
        $base = mb_substr(Str::beforeLast($name, '.'), 0, 255 - mb_strlen($extension) - 1);

        return ($base === '' ? 'document' : $base).'.'.$extension;
    }

    private function deleteFile(Attachment $attachment): void
    {
        /** @var Filesystem $disk */
        $disk = Storage::disk($attachment->disk);

        if (! $disk->delete($attachment->storage_key)) {
            Log::warning('A removed document file could not be deleted.', ['attachment_id' => $attachment->id]);
        }
    }
}
