<?php

namespace App\Services;

use Closure;
use Illuminate\Http\UploadedFile;
use ZipArchive;

class PackageDocumentValidator
{
    public const MAX_PPTX_BYTES = 25_000_000;

    public const MAX_PPTX_ENTRIES = 2000;

    public const MAX_PPTX_UNCOMPRESSED_BYTES = 150_000_000;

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
                $fail('Ukuran berkas dokumentasi maksimal 25 MB.');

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

            if ($hasPptxStructure && $zip->numFiles > self::MAX_PPTX_ENTRIES) {
                $zip->close();
                $fail('Berkas dokumentasi melebihi batas jumlah entri arsip.');

                return;
            }

            if ($hasPptxStructure) {
                $totalSize = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    $totalSize += (int) ($stat['size'] ?? 0);
                    if ($totalSize > self::MAX_PPTX_UNCOMPRESSED_BYTES) {
                        $zip->close();
                        $fail('Ukuran isi arsip dokumentasi melebihi batas aman.');

                        return;
                    }
                }
            }

            $zip->close();

            if (! $hasPptxStructure) {
                $fail('Berkas dokumentasi harus berupa file PPTX yang valid.');
            }
        };
    }
}
