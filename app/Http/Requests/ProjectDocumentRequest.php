<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ProjectDocumentRequest extends FormRequest
{
    /**
     * The largest accepted upload in kilobytes, capped by PHP's upload limit.
     */
    public static function maxKilobytes(): int
    {
        return min(
            (int) config('attachments.max_kilobytes'),
            (int) floor(UploadedFile::getMaxFilesize() / 1024),
        );
    }

    /**
     * The accepted file extensions.
     *
     * @return list<string>
     */
    public static function extensions(): array
    {
        /** @var array<string, list<string>> $formats */
        $formats = config('attachments.formats');

        return array_keys($formats);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'document' => [
                'required',
                'file',
                'extensions:'.implode(',', self::extensions()),
                'max:'.self::maxKilobytes(),
                $this->matchesExtension(...),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'document.required' => __('Choose a document to upload.'),
            'document.uploaded' => __('The document could not be uploaded. It may be larger than the server allows.'),
            'document.extensions' => __('Upload a :formats file.', ['formats' => strtoupper(implode(', ', self::extensions()))]),
            'document.max' => __('The document must not be larger than :size.', ['size' => self::formatKilobytes(self::maxKilobytes())]),
        ];
    }

    public static function formatKilobytes(int $kilobytes): string
    {
        return $kilobytes >= 1024 && $kilobytes % 1024 === 0
            ? ($kilobytes / 1024).' MB'
            : $kilobytes.' KB';
    }

    /**
     * Reject a file whose detected content does not match its extension.
     */
    private function matchesExtension(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        /** @var list<string> $types */
        $types = config('attachments.formats.'.strtolower($value->getClientOriginalExtension()), []);

        $detected = (string) $value->getMimeType();

        foreach ($types as $type) {
            if ($type === $detected || (str_ends_with($type, '/*') && str_starts_with($detected, substr($type, 0, -1)))) {
                return;
            }
        }

        $fail(__('The document contents do not match its file type.'));
    }
}
