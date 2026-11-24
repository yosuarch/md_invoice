<?php

declare(strict_types=1);

namespace App\Models;

/**
 * region: Indonesian administrative regions (Kepmendagri codes), seeded by RegionSeeder.
 * Level 1 = province (code "73"), level 2 = regency/city (code "73.71", parent_code "73"), level 3 = district / kecamatan
 * (code "73.71.01", parent_code "73.71"). Names are matched case-insensitively (stored addresses are lower case).
 * Reference data, so no audit rows.
 */
class RegionModel extends BaseModel
{
    protected $table          = 'region';
    protected $allowedFields  = ['code', 'parent_code', 'name', 'level'];
    protected bool $audited   = false;

    /**
     * Provinces ordered by name.
     *
     * @return list<array{code: string, name: string}>
     */
    public function provinces(): array
    {
        return $this->select('code, name')->where('level', 1)->orderBy('name')->findAll();
    }

    /**
     * Child regions of a region (regencies/cities of a province), ordered by name.
     *
     * @param string $parentCode Parent code, e.g. "73".
     *
     * @return list<array{code: string, name: string}>
     */
    public function children(string $parentCode): array
    {
        return $this->select('code, name')->where('parent_code', $parentCode)->orderBy('name')->findAll();
    }

    /**
     * Code of a province by its name (to preload the regency list when editing).
     *
     * @param string $name Province name.
     *
     * @return string|null
     */
    public function provinceCode(string $name): ?string
    {
        return $this->childCode(null, $name);
    }

    /**
     * Code of a child region by its name (regency/city of a province, district of a regency/city), case-insensitive.
     *
     * @param string|null $parentCode Parent code (null = provinces).
     * @param string      $name       Region name.
     *
     * @return string|null
     */
    public function childCode(?string $parentCode, string $name): ?string
    {
        $name = trim($name);

        if ($name === '') {
            return null;
        }

        $this->select('code')->where('LOWER(name)', mb_strtolower($name));
        $parentCode === null ? $this->where('level', 1) : $this->where('parent_code', $parentCode);
        $row = $this->first();

        return $row['code'] ?? null;
    }

    /**
     * Options for components/region_selects: all provinces, the regencies / cities of the chosen province and the
     * districts of the chosen regency / city.
     *
     * @param string $province Province name (old input or stored value).
     * @param string $city     Regency / city name.
     *
     * @return array{provinces: list<array{code: string, name: string}>, cities: list<array{code: string, name: string}>, districts: list<array{code: string, name: string}>}
     */
    public function formOptions(string $province, string $city): array
    {
        $code     = $province !== '' ? $this->provinceCode($province) : null;
        $cityCode = $code !== null ? $this->childCode($code, $city) : null;

        return [
            'provinces' => $this->provinces(),
            'cities'    => $code !== null ? $this->children($code) : [],
            'districts' => $cityCode !== null ? $this->children($cityCode) : [],
        ];
    }

    /**
     * Province, regency/city and district must come from the region list and belong together (case-insensitive).
     * Values already stored on the record (older free text) may stay unchanged.
     *
     * @param string                    $province Province name.
     * @param string                    $city     Regency/city name.
     * @param string                    $district District (kecamatan) name.
     * @param array<string, mixed>|null $current  Stored record when editing (province, city, district).
     *
     * @return array<string, string>|null field => message, or null when valid.
     */
    public function chainError(string $province, string $city, string $district, ?array $current = null): ?array
    {
        $province = trim($province);
        $city     = trim($city);
        $district = trim($district);
        $same     = static fn (string $a, ?string $b): bool => mb_strtolower($a) === mb_strtolower((string) $b);

        if ($current !== null && $same($province, $current['province'] ?? '') && $same($city, $current['city'] ?? '') && $same($district, $current['district'] ?? '')) {
            return null; // unchanged (may be legacy free text)
        }

        $code = $province !== '' ? $this->provinceCode($province) : null;

        if ($province !== '' && $code === null) {
            return ['province' => lang('Customers.selectProvinceFromList')];
        }

        $cityCode = $city !== '' && $code !== null ? $this->childCode($code, $city) : null;

        if ($city !== '' && $cityCode === null) {
            return ['city' => lang('Customers.selectCityOfProvince')];
        }

        if ($district !== '' && ($cityCode === null || $this->childCode($cityCode, $district) === null)) {
            return ['district' => lang('Customers.selectDistrictOfCity')];
        }

        return null;
    }

    /**
     * Place name printed before the document date: a regency / city name without "Kabupaten", "Kota" or
     * "Administrasi" ("Kabupaten Minahasa Utara" → "Minahasa Utara", "Kota Administrasi Jakarta Pusat" → "Jakarta Pusat").
     *
     * @param string $regionName Region name.
     *
     * @return string
     */
    public static function placeName(string $regionName): string
    {
        return trim((string) preg_replace('/^(kabupaten|kota|kab\.)\s+(administrasi\s+)?/iu', '', trim($regionName)));
    }

    /**
     * Document city options: province name => place names of its regencies / cities (sorted).
     *
     * @return array<string, list<string>>
     */
    public function documentCities(): array
    {
        $rows = $this->db->table('region c')->select('p.name AS province, c.name AS city')
            ->join('region p', 'p.code = c.parent_code')->where('c.level', 2)
            ->orderBy('p.name')->orderBy('c.name')->get()->getResultArray();
        $out = [];

        foreach ($rows as $r) {
            $place = self::placeName($r['city']);

            if (! in_array($place, $out[$r['province']] ?? [], true)) {
                $out[$r['province']][] = $place;
            }
        }

        foreach ($out as &$places) {
            sort($places);
        }

        return $out;
    }
}
