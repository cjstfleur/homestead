<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Attachment Storage Disk
    |--------------------------------------------------------------------------
    |
    | The private disk that stores uploaded documents. It must not be served
    | publicly; files are only returned through authorized download routes.
    |
    */

    'disk' => env('ATTACHMENTS_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Maximum Upload Size
    |--------------------------------------------------------------------------
    |
    | The largest accepted document, in kilobytes. PHP's upload_max_filesize
    | and post_max_size must be at least this large, or the lower PHP limit
    | applies.
    |
    */

    'max_kilobytes' => (int) env('ATTACHMENTS_MAX_KILOBYTES', 20480),

    /*
    |--------------------------------------------------------------------------
    | Upload Rate Limit
    |--------------------------------------------------------------------------
    |
    | The number of documents a user may upload per minute.
    |
    */

    'uploads_per_minute' => (int) env('ATTACHMENTS_UPLOADS_PER_MINUTE', 20),

    /*
    |--------------------------------------------------------------------------
    | Allowed Formats
    |--------------------------------------------------------------------------
    |
    | File extensions mapped to the content types detected from the uploaded
    | bytes. An upload is accepted only when its extension is listed and its
    | detected content type matches that extension. A type ending in "/*"
    | matches any subtype. Only PDF, JPEG, PNG and WebP preview in the
    | browser; every other format is downloaded.
    |
    */

    'formats' => [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'heic' => ['image/heic', 'image/heif'],
        'txt' => ['text/*', 'application/json'],
        'csv' => ['text/*', 'application/csv'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    ],

];
