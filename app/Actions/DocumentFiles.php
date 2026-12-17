<?php

namespace App\Actions;

use App\Models\Attachment;
use App\Models\User;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Stores, serves and removes the private files behind documents, whatever
 * record they belong to. Every upload gets its own random storage key, so
 * removing one document never touches another document's file.
 */
class DocumentFiles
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

    /**
     * Store the upload, then record it for the target that $target returns. $target
     * runs inside the transaction that saves the record: it must lock the target,
     * recheck that it accepts documents and return the target's columns. If the
     * record is not saved, the stored file is deleted.
     *
     * @param  Closure(): array<string, int|null>  $target
     */
    public function store(UploadedFile $file, ?User $uploader, Closure $target): Attachment
    {
        $disk = (string) config('attachments.disk');
        $name = Str::random(40);
        $key = 'attachments/'.$name;
        $metadata = [
            'original_name' => $this->originalName($file),
            'mime_type' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'uploaded_by_id' => $uploader?->id,
            'disk' => $disk,
            'storage_key' => $key,
        ];

        if (Storage::disk($disk)->putFileAs('attachments', $file, $name) === false) {
            throw ValidationException::withMessages(['document' => __('The document could not be saved. Try again.')]);
        }

        try {
            return DB::transaction(function () use ($target, $metadata): Attachment {
                $attachment = (new Attachment)->forceFill([...$metadata, ...$target()]);
                $attachment->save();

                return $attachment;
            });
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($key);

            throw $exception;
        }
    }

    /**
     * Remove the document that $find returns, then its stored file. $find runs inside
     * the transaction that deletes the record: it must lock the document's target,
     * recheck that removal is allowed and return the document, or null if it is gone.
     *
     * @param  Closure(): ?Attachment  $find
     */
    public function remove(Closure $find): void
    {
        $removed = DB::transaction(function () use ($find): ?Attachment {
            $document = $find();
            $document?->delete();

            return $document;
        });

        if ($removed !== null) {
            $this->deleteFile($removed);
        }
    }

    /**
     * Return the original bytes. Only safe types display in the browser; everything else downloads.
     */
    public function response(Attachment $attachment, bool $preview = false): StreamedResponse
    {
        $disk = Storage::disk($attachment->disk);
        $inline = $preview && $attachment->isPreviewable();

        abort_unless($disk->exists($attachment->storage_key), 404);

        return $disk->response($attachment->storage_key, $attachment->original_name, [
            ...self::HEADERS,
            'Content-Type' => $inline ? $attachment->mime_type : 'application/octet-stream',
        ], $inline ? 'inline' : 'attachment');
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

    /**
     * Delete the file unless another record still refers to it, so removing one
     * reference can never erase a file that another document keeps.
     */
    private function deleteFile(Attachment $attachment): void
    {
        $referenced = Attachment::query()
            ->where('disk', $attachment->disk)
            ->where('storage_key', $attachment->storage_key)
            ->exists();

        if ($referenced) {
            return;
        }

        if (! Storage::disk($attachment->disk)->delete($attachment->storage_key)) {
            Log::warning('A removed document file could not be deleted.', ['attachment_id' => $attachment->id]);
        }
    }
}
