<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Create an upload whose content type is detected from its bytes, like a real request.
     */
    public static function realUpload(string $name, string $contents): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, null, null, true);
    }

    /**
     * The bytes of a minimal PDF; $marker makes two documents' bytes differ.
     */
    public static function pdfBytes(string $marker = ''): string
    {
        return "%PDF-1.4\n1 0 obj<<>>endobj\n{$marker}trailer<<>>\n%%EOF\n";
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
