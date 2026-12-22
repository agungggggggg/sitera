<?php

namespace App\Services;

use Illuminate\Support\Facades\File;

class RegionCatalog
{
    /**
     * @var array<string, array<int, string>>|null
     */
    private ?array $cachedRegions = null;

    /**
     * @return array<string, array<int, string>>
     */
    private function regions(): array
    {
        return $this->cachedRegions ??= File::json(resource_path('data/regions-id.json'));
    }

    public function all(): array
    {
        $catalog = [];
        foreach ($this->provinceNames() as $province) {
            $catalog[$province] = $this->regenciesFor($province);
        }

        return $catalog;
    }

    public function provinceNames(): array
    {
        return array_keys($this->regions());
    }

    /**
     * Resolve a province name typed with any casing or spacing to the official catalog spelling.
     */
    public function canonicalProvince(?string $name): ?string
    {
        $needle = $this->fold($name);
        if ($needle === '') {
            return null;
        }

        foreach ($this->provinceNames() as $province) {
            if ($this->fold($province) === $needle) {
                return $province;
            }
        }

        return null;
    }

    /**
     * Resolve a regency name (with or without the "Kabupaten"/"Kota" prefix, any casing) to its catalog value.
     */
    public function canonicalRegency(?string $province, ?string $name): ?string
    {
        $officialProvince = $this->canonicalProvince($province);
        $needle = $this->fold($name);
        if ($officialProvince === null || $needle === '') {
            return null;
        }

        $expanded = preg_replace('/^kab\.\s*/u', 'kabupaten ', $needle) ?? $needle;
        foreach ($this->regenciesFor($officialProvince) as $regency) {
            if (in_array($needle, [$this->fold($regency['value']), $this->fold($regency['label'])], true)
                || in_array($expanded, [$this->fold($regency['value']), $this->fold($regency['label'])], true)) {
                return $regency['value'];
            }
        }

        return null;
    }

    /**
     * Normalize a typed province/regency pair to catalog spelling, keeping the trimmed input when unknown.
     *
     * @return array{0: string, 1: string}
     */
    public function normalizePair(?string $province, ?string $regency): array
    {
        $cleanProvince = trim(preg_replace('/\s+/u', ' ', (string) $province) ?? '');
        $cleanRegency = trim(preg_replace('/\s+/u', ' ', (string) $regency) ?? '');
        $officialProvince = $this->canonicalProvince($cleanProvince) ?? $cleanProvince;
        $officialRegency = $this->canonicalRegency($officialProvince, $cleanRegency) ?? $cleanRegency;

        return [$officialProvince, $officialRegency];
    }

    public function regenciesFor(string $province): array
    {
        $official = $this->regions()[$this->canonicalProvince($province) ?? $province] ?? [];
        $normalized = array_map(fn (string $name): string => preg_replace('/^(Kabupaten|Kota) /u', '', $name), $official);
        $counts = array_count_values($normalized);

        return array_map(function (string $name) use ($counts): array {
            $value = preg_replace('/^(Kabupaten|Kota) /u', '', $name);
            if ($counts[$value] > 1) {
                $value = $name;
            }

            return ['value' => $value, 'label' => $name];
        }, $official);
    }

    private function fold(?string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $value) ?? ''));
    }
}
