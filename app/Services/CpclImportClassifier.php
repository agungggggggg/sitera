<?php

namespace App\Services;

use App\Models\CpclRecord;

class CpclImportClassifier
{
    private const FIELDS = ['no', 'nama_di', 'kewenangan', 'keterangan', 'provinsi', 'kabupaten', 'kecamatan', 'desa', 'kel_tani', 'nama_ketua', 'realisasi', 'luas_ha', 'x', 'y'];

    private const PROVINCE_ALIASES = [
        'di yogyakarta' => 'Daerah Istimewa Yogyakarta',
        'd.i. yogyakarta' => 'Daerah Istimewa Yogyakarta',
        'd.i yogyakarta' => 'Daerah Istimewa Yogyakarta',
        'diy' => 'Daerah Istimewa Yogyakarta',
        'yogyakarta' => 'Daerah Istimewa Yogyakarta',
        'd.k.i. jakarta' => 'DKI Jakarta',
        'd.k.i jakarta' => 'DKI Jakarta',
        'jakarta' => 'DKI Jakarta',
        'daerah khusus ibukota jakarta' => 'DKI Jakarta',
        'bangka belitung' => 'Kepulauan Bangka Belitung',
        'nad' => 'Aceh',
        'nanggroe aceh darussalam' => 'Aceh',
    ];

    private const MAX_LENGTHS = [
        'no' => 30,
        'nama_di' => 150,
        'kewenangan' => 100,
        'keterangan' => 255,
        'provinsi' => 100,
        'kabupaten' => 100,
        'kecamatan' => 100,
        'desa' => 100,
        'kel_tani' => 150,
        'nama_ketua' => 150,
        'realisasi' => 100,
    ];

    public function __construct(
        private readonly ?RegionCatalog $regionCatalog = null,
    ) {}

    /**
     * Classify parsed CPCL rows for the import preview.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, int>}
     */
    public function classify(array $rows): array
    {
        $catalog = $this->regions();
        $provinceLookup = [];
        foreach ($catalog->provinceNames() as $provinceName) {
            $provinceLookup[mb_strtolower($provinceName)] = $provinceName;
        }
        $regencyLookupCache = [];

        $classified = [];
        foreach ($rows as $row) {
            $row = $this->normalizeRowRegions($row, $catalog, $provinceLookup, $regencyLookupCache);
            $missing = array_values(array_filter(['nama_di', 'provinsi', 'kabupaten', 'kecamatan', 'desa', 'kel_tani'], fn ($key) => trim((string) ($row[$key] ?? '')) === ''));
            $invalid = $this->validateRow($row);

            if ($invalid !== null || $missing !== []) {
                $row['_status'] = 'Tidak valid';
                $row['_reason'] = $invalid ?? 'Kolom wajib kosong: '.implode(', ', $missing).'.';
                foreach (self::MAX_LENGTHS as $field => $max) {
                    if (isset($row[$field]) && is_string($row[$field]) && mb_strlen($row[$field]) > $max) {
                        $row[$field] = mb_substr($row[$field], 0, $max).'...';
                    }
                }
            } else {
                $row['_status'] = 'Baru valid';
                $row['_reason'] = 'Siap ditambahkan setelah konfirmasi.';
            }
            $classified[] = $row;
        }

        $groups = [];
        $provinces = [];
        foreach ($classified as $index => $row) {
            if ($row['_status'] !== 'Baru valid') {
                continue;
            }
            $groups[$this->identity($row)][] = $index;
            $provinces[$row['provinsi']] = true;
        }

        $existingByIdentity = [];
        if ($provinces !== []) {
            CpclRecord::query()
                ->where(function ($query) use ($provinces): void {
                    foreach (array_keys($provinces) as $province) {
                        $query->orWhereRaw('LOWER(provinsi) = ?', [mb_strtolower((string) $province)]);
                    }
                })
                ->get()
                ->each(function (CpclRecord $record) use (&$existingByIdentity): void {
                    $existingByIdentity[$this->identity($record->toArray())] = $record;
                });
        }

        foreach ($groups as $identityKey => $indices) {
            $candidate = $classified[$indices[0]];
            $existing = $existingByIdentity[$identityKey] ?? null;

            if ($existing) {
                $same = $this->sameContent($existing->only(self::FIELDS), $this->toModelData($candidate));
                foreach ($indices as $index) {
                    $classified[$index]['_status'] = $same ? 'Duplikat' : 'Konflik';
                    $classified[$index]['_reason'] = $same ? 'Identitas dan isi sama dengan data yang sudah ada.' : 'Identitas CPCL sudah ada dengan isi berbeda; data lama tidak ditimpa.';
                }

                continue;
            }

            $different = false;
            foreach (array_slice($indices, 1) as $index) {
                if (! $this->sameContent($this->toModelData($candidate), $this->toModelData($classified[$index]))) {
                    $different = true;
                }
            }
            if ($different) {
                foreach ($indices as $index) {
                    $classified[$index]['_status'] = 'Konflik';
                    $classified[$index]['_reason'] = 'Identitas yang sama muncul lebih dari sekali dengan isi berbeda; semua baris ditahan.';
                }
            } else {
                foreach (array_slice($indices, 1) as $index) {
                    $classified[$index]['_status'] = 'Duplikat';
                    $classified[$index]['_reason'] = 'Baris identik berulang dalam file; hanya satu baris yang akan ditambahkan.';
                }
            }
        }

        $summary = ['Baru valid' => 0, 'Duplikat' => 0, 'Konflik' => 0, 'Tidak valid' => 0];
        foreach ($classified as $row) {
            $summary[$row['_status']]++;
        }

        return [$classified, $summary];
    }

    /**
     * Normalize a preview row to the fields accepted by the CPCL model.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function toModelData(array $row): array
    {
        $data = [];
        foreach (self::FIELDS as $field) {
            $value = trim((string) ($row[$field] ?? ''));
            $data[$field] = $value === '' ? null : $value;
        }
        foreach (['luas_ha', 'x', 'y'] as $number) {
            if ($data[$number] === null) {
                continue;
            }
            $normalized = $this->normalizeNumber($data[$number]);
            $data[$number] = (float) $normalized;
        }

        return $data;
    }

    /**
     * Determine whether a stored CPCL record has the same importable content as a row.
     *
     * @param  array<string, mixed>  $row
     */
    public function matchesRecord(CpclRecord $record, array $row): bool
    {
        return $this->sameContent($record->only(self::FIELDS), $this->toModelData($row));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function validateRow(array $row): ?string
    {
        foreach (self::MAX_LENGTHS as $field => $max) {
            $value = trim((string) ($row[$field] ?? ''));
            if ($value !== '' && mb_strlen($value) > $max) {
                return $field.' melebihi batas '.$max.' karakter.';
            }
        }

        foreach (['luas_ha', 'x', 'y'] as $numeric) {
            $raw = trim((string) ($row[$numeric] ?? ''));
            if ($raw === '') {
                continue;
            }
            $normalized = $this->normalizeNumber($raw);
            if (! is_numeric($normalized)) {
                return $numeric.' harus berupa angka.';
            }
            $val = (float) $normalized;
            if ($numeric === 'luas_ha' && ($val < 0 || $val > 9999999999.99)) {
                return 'luas_ha harus bernilai antara 0 dan 9999999999.99.';
            }
            if ($numeric === 'x' && ($val < -180 || $val > 180)) {
                return 'x harus bernilai antara -180 dan 180.';
            }
            if ($numeric === 'y' && ($val < -90 || $val > 90)) {
                return 'y harus bernilai antara -90 dan 90.';
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $provinceLookup
     * @param  array<string, array<string, string>>  $regencyLookupCache
     * @return array<string, mixed>
     */
    private function normalizeRowRegions(array $row, RegionCatalog $catalog, array $provinceLookup, array &$regencyLookupCache): array
    {
        $provRaw = preg_replace('/\s+/', ' ', trim((string) ($row['provinsi'] ?? ''))) ?? '';
        $provLower = mb_strtolower($provRaw);
        if ($provRaw !== '' && isset(self::PROVINCE_ALIASES[$provLower])) {
            $provRaw = self::PROVINCE_ALIASES[$provLower];
            $provLower = mb_strtolower($provRaw);
        }
        if ($provRaw !== '' && isset($provinceLookup[$provLower])) {
            $row['provinsi'] = $provinceLookup[$provLower];
        } else {
            $row['provinsi'] = $provRaw;
        }

        $kabRaw = preg_replace('/\s+/', ' ', trim((string) ($row['kabupaten'] ?? ''))) ?? '';
        if ($kabRaw !== '' && isset($provinceLookup[mb_strtolower($row['provinsi'])])) {
            $officialProvince = $row['provinsi'];
            if (! isset($regencyLookupCache[$officialProvince])) {
                $map = [];
                foreach ($catalog->regenciesFor($officialProvince) as $item) {
                    $map[mb_strtolower($item['value'])] = $item['value'];
                    $map[mb_strtolower($item['label'])] = $item['value'];
                }
                $regencyLookupCache[$officialProvince] = $map;
            }
            $lookup = $regencyLookupCache[$officialProvince];
            $expanded = preg_replace('/^kab\.\s*/iu', 'Kabupaten ', $kabRaw) ?? $kabRaw;
            $row['kabupaten'] = $lookup[mb_strtolower($kabRaw)]
                ?? $lookup[mb_strtolower($expanded)]
                ?? $kabRaw;
        } else {
            $row['kabupaten'] = $kabRaw;
        }

        return $row;
    }

    private function normalizeNumber(string $raw): string
    {
        $cleaned = str_replace(' ', '', trim($raw));
        if (preg_match('/^-?\d{1,3}(\.\d{3})+,\d+$/', $cleaned) === 1) {
            return str_replace(['.', ','], ['', '.'], $cleaned);
        }
        if (preg_match('/^-?\d+,\d+$/', $cleaned) === 1) {
            return str_replace(',', '.', $cleaned);
        }

        return $cleaned;
    }

    private function regions(): RegionCatalog
    {
        return $this->regionCatalog ?? app(RegionCatalog::class);
    }

    /**
     * Compare normalized importable values.
     *
     * @param  array<string, mixed>  $left
     * @param  array<string, mixed>  $right
     */
    private function sameContent(array $left, array $right): bool
    {
        foreach (self::FIELDS as $field) {
            $a = trim((string) ($left[$field] ?? ''));
            $b = trim((string) ($right[$field] ?? ''));
            if (in_array($field, ['luas_ha', 'x', 'y'], true) && $a !== '' && $b !== '' && is_numeric($a) && is_numeric($b)) {
                if ((float) $a !== (float) $b) {
                    return false;
                }
            } elseif (mb_strtolower($a) !== mb_strtolower($b)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Build the case-insensitive identity key used to group duplicate rows.
     *
     * @param  array<string, mixed>  $row
     */
    private function identity(array $row): string
    {
        return implode('|', array_map(static fn ($key) => mb_strtolower(trim((string) ($row[$key] ?? ''))), ['provinsi', 'kabupaten', 'kecamatan', 'desa', 'kel_tani']));
    }
}
