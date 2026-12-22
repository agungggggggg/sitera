<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;
use XMLReader;
use ZipArchive;

class CpclSpreadsheetReader
{
    private const MAX_ROWS = 10000;

    private const MAX_COLUMNS = 50;

    private const MAX_ZIP_ENTRIES = 1000;

    private const MAX_UNCOMPRESSED_BYTES = 100_000_000;

    private const MAX_STREAM_BYTES = 80_000_000;

    private const MAX_SHARED_STRINGS = 200_000;

    private const ALIASES = [
        'no' => ['no', 'nomor'],
        'nama_di' => ['namadi', 'namadaerahirigasi'],
        'kewenangan' => ['kewenangan'],
        'keterangan' => ['keterangan'],
        'provinsi' => ['provinsi'],
        'kabupaten' => ['kabkota', 'kabupatenkota', 'kabupaten', 'kota'],
        'kecamatan' => ['kecamatan'],
        'desa' => ['desakelurahan', 'desa', 'kelurahan'],
        'kel_tani' => ['keltani', 'kelompoktani'],
        'nama_ketua' => ['namaketua'],
        'realisasi' => ['realisasi'],
        'luas_ha' => ['luasha', 'luas'],
        'x' => ['x'],
        'y' => ['y'],
    ];

    /**
     * Read and map rows from an uploaded CPCL CSV or XLSX file.
     *
     * @return array<int, array<string, mixed>>
     */
    public function read(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());

        return match ($extension) {
            'csv' => $this->readCsv($file->getRealPath()),
            'xlsx' => $this->readXlsx($file->getRealPath()),
            default => throw new RuntimeException('Format impor CPCL hanya mendukung file CSV (.csv) atau Excel (.xlsx).'),
        };
    }

    /**
     * Parse CSV rows using auto-detected comma or semicolon delimiter.
     *
     * @return array<int, array<string, mixed>>
     */
    private function readCsv(string $path): array
    {
        $delimiter = $this->detectDelimiter($path);
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('File CSV tidak dapat dibaca.');
        }

        try {
            $rows = [];
            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                $rows[] = array_map(static fn ($value) => is_string($value) ? trim($value) : '', $row);
                if (count($rows) > self::MAX_ROWS + 10) {
                    throw new RuntimeException('Maksimal 10.000 baris data per file.');
                }
            }
        } finally {
            fclose($handle);
        }

        if (isset($rows[0][0])) {
            $rows[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $rows[0][0]);
        }

        return $this->mapRows($rows);
    }

    /**
     * Stream-read the first worksheet of an XLSX archive without executing formulas or loading full DOMs.
     *
     * @return array<int, array<string, mixed>>
     */
    private function readXlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('File Excel (.xlsx) tidak valid atau rusak.');
        }

        if ($zip->numFiles > self::MAX_ZIP_ENTRIES) {
            $zip->close();
            throw new RuntimeException('File Excel (.xlsx) melebihi batas jumlah entri arsip yang diizinkan.');
        }

        $totalUncompressed = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $totalUncompressed += (int) ($stat['size'] ?? 0);
            if ($totalUncompressed > self::MAX_UNCOMPRESSED_BYTES) {
                $zip->close();
                throw new RuntimeException('Ukuran isi arsip Excel (.xlsx) melebihi batas aman.');
            }
        }

        $tempSheetPath = null;
        try {
            $sharedStrings = $this->readSharedStrings($zip);
            $sheetEntry = $this->resolveFirstWorksheetPath($zip);
            $stream = $zip->getStream($sheetEntry);
            if ($stream === false) {
                throw new RuntimeException('Worksheet pertama pada file Excel (.xlsx) tidak ditemukan.');
            }

            $tempSheetPath = tempnam(sys_get_temp_dir(), 'sitera_xlsx_sheet_');
            if ($tempSheetPath === false) {
                fclose($stream);
                throw new RuntimeException('Tidak dapat menyiapkan pembacaan sementara untuk file Excel.');
            }

            $out = fopen($tempSheetPath, 'wb');
            if ($out === false) {
                fclose($stream);
                throw new RuntimeException('Tidak dapat menulis stream worksheet sementara.');
            }
            $copied = stream_copy_to_stream($stream, $out, self::MAX_STREAM_BYTES + 1);
            fclose($stream);
            fclose($out);
            if ($copied === false || $copied > self::MAX_STREAM_BYTES) {
                throw new RuntimeException('Worksheet Excel (.xlsx) melebihi batas ukuran aman.');
            }

            $rows = $this->parseWorksheetXml($tempSheetPath, $sharedStrings);
        } finally {
            $zip->close();
            if ($tempSheetPath !== null && is_file($tempSheetPath)) {
                @unlink($tempSheetPath);
            }
        }

        return $this->mapRows($rows);
    }

    /**
     * @return array<int, string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $stream = $zip->getStream('xl/sharedStrings.xml');
        if ($stream === false) {
            return [];
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'sitera_xlsx_sst_');
        if ($tempPath === false) {
            fclose($stream);

            return [];
        }

        $strings = [];
        try {
            $out = fopen($tempPath, 'wb');
            if ($out === false) {
                fclose($stream);

                return [];
            }
            $copied = stream_copy_to_stream($stream, $out, self::MAX_STREAM_BYTES + 1);
            fclose($stream);
            fclose($out);
            if ($copied === false || $copied > self::MAX_STREAM_BYTES) {
                return [];
            }

            $reader = new XMLReader;
            if (! @$reader->open($tempPath, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT)) {
                return [];
            }

            try {
                $inSi = false;
                $currentText = '';
                while (@$reader->read()) {
                    if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                        $inSi = true;
                        $currentText = '';
                    } elseif ($inSi && $reader->nodeType === XMLReader::ELEMENT && $reader->localName === 't') {
                        $currentText .= $reader->readString();
                    } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'si') {
                        $strings[] = trim($currentText);
                        $inSi = false;
                        if (count($strings) >= self::MAX_SHARED_STRINGS) {
                            break;
                        }
                    }
                }
            } finally {
                $reader->close();
            }
        } finally {
            @unlink($tempPath);
        }

        return $strings;
    }

    private function resolveFirstWorksheetPath(ZipArchive $zip): string
    {
        $fallback = 'xl/worksheets/sheet1.xml';
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (! is_string($workbookXml) || ! is_string($relsXml)) {
            return $zip->locateName($fallback) !== false ? $fallback : throw new RuntimeException('Struktur worksheet Excel (.xlsx) tidak valid.');
        }

        $rid = null;
        $wbReader = new XMLReader;
        if (@$wbReader->XML($workbookXml, 'UTF-8', LIBXML_NONET)) {
            while (@$wbReader->read()) {
                if ($wbReader->nodeType === XMLReader::ELEMENT && $wbReader->localName === 'sheet') {
                    $rid = $wbReader->getAttribute('r:id') ?? $wbReader->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    if ($rid !== null && $rid !== '') {
                        break;
                    }
                }
            }
            $wbReader->close();
        }

        if ($rid === null || $rid === '') {
            return $fallback;
        }

        $relsReader = new XMLReader;
        if (@$relsReader->XML($relsXml, 'UTF-8', LIBXML_NONET)) {
            while (@$relsReader->read()) {
                if ($relsReader->nodeType === XMLReader::ELEMENT && $relsReader->localName === 'Relationship') {
                    if ($relsReader->getAttribute('Id') === $rid) {
                        $target = (string) $relsReader->getAttribute('Target');
                        $relsReader->close();
                        $target = ltrim($target, '/');

                        return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                    }
                }
            }
            $relsReader->close();
        }

        return $fallback;
    }

    /**
     * @param  array<int, string>  $sharedStrings
     * @return array<int, array<int, string>>
     */
    private function parseWorksheetXml(string $xmlPath, array $sharedStrings): array
    {
        $reader = new XMLReader;
        if (! @$reader->open($xmlPath, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('Worksheet Excel (.xlsx) tidak dapat dibaca.');
        }

        $rows = [];
        $currentRow = [];
        $maxCol = -1;
        $inRow = false;
        $inCell = false;
        $cellType = '';
        $cellColIndex = 0;
        $cellValue = '';
        $inInlineString = false;

        try {
            while (@$reader->read()) {
                if ($reader->nodeType === XMLReader::ELEMENT) {
                    $name = $reader->localName;
                    if ($name === 'row') {
                        $inRow = true;
                        $currentRow = [];
                        $maxCol = -1;
                    } elseif ($inRow && $name === 'c') {
                        $inCell = true;
                        $cellType = (string) ($reader->getAttribute('t') ?? '');
                        $ref = (string) ($reader->getAttribute('r') ?? '');
                        $cellColIndex = $ref !== '' ? $this->columnIndexFromRef($ref) : ($maxCol + 1);
                        $cellValue = '';
                        $inInlineString = false;
                    } elseif ($inCell && $name === 'is') {
                        $inInlineString = true;
                    } elseif ($inCell && $name === 't' && $inInlineString) {
                        $cellValue .= $reader->readString();
                    } elseif ($inCell && $name === 'v') {
                        $cellValue = $reader->readString();
                    }
                } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                    $name = $reader->localName;
                    if ($inCell && $name === 'is') {
                        $inInlineString = false;
                    } elseif ($inCell && $name === 'c') {
                        if ($cellColIndex < self::MAX_COLUMNS) {
                            $resolved = match ($cellType) {
                                's' => $sharedStrings[(int) $cellValue] ?? '',
                                'b' => $cellValue === '1' ? '1' : '0',
                                default => trim($cellValue),
                            };
                            $currentRow[$cellColIndex] = $resolved;
                            if ($cellColIndex > $maxCol) {
                                $maxCol = $cellColIndex;
                            }
                        }
                        $inCell = false;
                    } elseif ($inRow && $name === 'row') {
                        if ($maxCol >= 0) {
                            $denseRow = [];
                            for ($i = 0; $i <= $maxCol; $i++) {
                                $denseRow[] = $currentRow[$i] ?? '';
                            }
                            $rows[] = $denseRow;
                        } else {
                            $rows[] = [];
                        }
                        $inRow = false;

                        if (count($rows) > self::MAX_ROWS + 10) {
                            throw new RuntimeException('Maksimal 10.000 baris data per file.');
                        }
                    }
                }
            }
        } finally {
            $reader->close();
        }

        return $rows;
    }

    private function columnIndexFromRef(string $cellRef): int
    {
        if (preg_match('/^([A-Za-z]+)/', $cellRef, $matches) !== 1) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;
        $length = strlen($letters);
        for ($i = 0; $i < $length; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }

    private function detectDelimiter(string $path): string
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return ',';
        }

        $commaScore = 0;
        $semicolonScore = 0;

        try {
            $checked = 0;
            while ($checked < 10 && ($line = fgets($handle)) !== false) {
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }
                $unquoted = preg_replace('/"[^"]*"/', '', $trimmed) ?? $trimmed;
                $commaScore += substr_count($unquoted, ',');
                $semicolonScore += substr_count($unquoted, ';');
                $checked++;
            }
        } finally {
            fclose($handle);
        }

        return $semicolonScore > $commaScore ? ';' : ',';
    }

    /**
     * Map raw matrix rows into normalized CPCL fields.
     *
     * @param  array<int, array<int, string>>  $matrix
     * @return array<int, array<string, mixed>>
     */
    private function mapRows(array $matrix): array
    {
        if (count($matrix) < 2) {
            throw new RuntimeException('File impor harus berisi satu baris header dan minimal satu baris data.');
        }

        $headerIndex = null;
        $mapping = [];
        foreach (array_slice($matrix, 0, 10, true) as $index => $row) {
            $candidate = $this->matchHeaderRow($row);
            if ($candidate !== null) {
                $headerIndex = $index;
                $mapping = $candidate;
                break;
            }
        }

        if ($headerIndex === null) {
            throw new RuntimeException('Header CPCL tidak ditemukan. Gunakan template SITERA dan pastikan kolom Nama DI, Provinsi, Kab_Kota, dan Kel_Tani tersedia.');
        }

        $rows = [];
        foreach (array_slice($matrix, $headerIndex + 1, null, true) as $rowIndex => $row) {
            if ($this->matchHeaderRow($row) !== null) {
                continue;
            }

            $record = [];
            foreach (self::ALIASES as $field => $_) {
                $record[$field] = isset($mapping[$field]) ? trim((string) ($row[$mapping[$field]] ?? '')) : '';
            }
            if (count(array_filter($record, static fn ($value) => $value !== '')) === 0) {
                continue;
            }
            $record['_row'] = $rowIndex + 1;
            $rows[] = $record;
            if (count($rows) > self::MAX_ROWS) {
                throw new RuntimeException('Maksimal 10.000 baris data per file.');
            }
        }

        if ($rows === []) {
            throw new RuntimeException('File impor tidak memiliki baris data di bawah header.');
        }

        return $rows;
    }

    /**
     * Match a candidate header row against known CPCL column aliases.
     *
     * @param  array<int, string>  $row
     * @return array<string, int>|null
     */
    private function matchHeaderRow(array $row): ?array
    {
        $candidate = [];
        foreach ($row as $column => $label) {
            $normalized = preg_replace('/[^a-z0-9]/', '', strtolower((string) $label));
            foreach (self::ALIASES as $field => $aliases) {
                if (in_array($normalized, $aliases, true)) {
                    $candidate[$field] = $column;
                }
            }
        }

        if (isset($candidate['nama_di'], $candidate['provinsi'], $candidate['kabupaten'], $candidate['kel_tani'])) {
            return $candidate;
        }

        return null;
    }
}
