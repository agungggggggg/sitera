<?php

namespace App\Services;

use Closure;
use Illuminate\Http\UploadedFile;
use ZipArchive;

class PackageDocumentValidator
{
    public const MAX_PPTX_BYTES = 25_000_000;

    public static function pdfRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value instanceof UploadedFile) {
                return;
            }

            $path = $value->getRealPath();
            $handle = is_string($path) && $path !== '' ? @fopen($path, 'rb') : false;
            $header = $handle !== false ? fread($handle, 5) : false;
            if ($handle !== false) {
                fclose($handle);
            }

            if ($header !== '%PDF-') {
                $fail('Berkas harus berupa file PDF yang valid.');
            }
        };
    }

    public static function pptxRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value instanceof UploadedFile) {
                return;
            }

            if (($value->getSize() ?? 0) > self::MAX_PPTX_BYTES) {
                $fail('Ukuran berkas dokumentasi maksimal 25.000.000 byte.');

                return;
            }

            $path = $value->getRealPath();
            $zip = new ZipArchive;
            if (! is_string($path) || $path === '' || $zip->open($path) !== true) {
                $fail('Berkas dokumentasi harus berupa file PPTX yang valid.');

                return;
            }

            $hasPptxStructure = $zip->locateName('[Content_Types].xml') !== false
                && $zip->locateName('ppt/presentation.xml') !== false;
            $zip->close();

            if (! $hasPptxStructure) {
                $fail('Berkas dokumentasi harus berupa file PPTX yang valid.');
            }
        };
    }
}
