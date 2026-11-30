<?php

declare(strict_types=1);

namespace App\Models;

use App\Libraries\TaxFormula;
use App\Services\DocumentTotals;

/**
 * Lookup: tax rates with validity periods. UNIQUE (code, valid_from): a rate change is a new row.
 */
class TaxRateModel extends LookupModel
{
    protected $table              = 'tax_rate';
    protected $allowedFields      = ['code', 'rate', 'dpp_numerator', 'dpp_denominator', 'formula', 'valid_from', 'valid_to'];
    protected array $nullable     = ['valid_to', 'dpp_numerator', 'dpp_denominator', 'formula'];
    protected array $fieldLabels = ['rate' => 'Rate (%)'];
    protected array $referencedBy = ['product_list' => 'tax_rate_id'];

    protected $validationRules = [
        'code'       => 'required|max_length[16]|regex_match[/^[A-Z][A-Z0-9_]*$/]',
        'rate'       => 'required|decimal|greater_than_equal_to[0]|less_than_equal_to[100]',
        'dpp_numerator'   => 'permit_empty|is_natural_no_zero|less_than_equal_to[1000]',
        'dpp_denominator' => 'permit_empty|is_natural_no_zero|less_than_equal_to[1000]',
        'formula'    => 'permit_empty|max_length[255]',
        'valid_from' => 'required|valid_date[Y-m-d]',
        'valid_to'   => 'permit_empty|valid_date[Y-m-d]',
    ];

    protected $beforeInsert = ['normalizeFormula'];
    protected $beforeUpdate = ['normalizeFormula'];

    protected $validationMessages = [
        'code' => ['regex_match' => 'Use UPPER_SNAKE_CASE (A-Z, 0-9, _), starting with a letter.'],
    ];

    /**
     * Composite uniqueness (code, valid_from) and valid_to >= valid_from.
     *
     * @param array<string, mixed> $data Submitted values.
     * @param int|null             $id   Row being edited.
     *
     * @return array<string, string>
     */
    public function extraErrors(array $data, ?int $id): array
    {
        return $this->periodErrors($data, $id) + self::factorErrors($data) + self::formulaErrors($data);
    }

    /**
     * Tax formula check (pure): empty, or a valid linear formula (App\Libraries\TaxFormula) on a code with a rate
     * above 0.
     *
     * @param array<string, mixed> $data Submitted values.
     *
     * @return array<string, string> Field errors.
     */
    public static function formulaErrors(array $data): array
    {
        $formula = TaxFormula::normalize(isset($data['formula']) ? (string) $data['formula'] : null);

        if ($formula === null) {
            return [];
        }

        if (! is_numeric($data['rate'] ?? null) || bccomp((string) $data['rate'], '0', 2) <= 0) {
            return ['formula' => lang('Fields.msg__tax_rate__formula_rate')];
        }

        $error = TaxFormula::validate($formula);

        return $error === null ? [] : ['formula' => $error];
    }

    /**
     * beforeInsert / beforeUpdate: store the formula normalised (lower case, single spaces; '' = NULL).
     *
     * @param array<string, mixed> $event Model event.
     *
     * @return array<string, mixed>
     */
    protected function normalizeFormula(array $event): array
    {
        if (array_key_exists('formula', $event['data'] ?? [])) {
            $event['data']['formula'] = TaxFormula::normalize($event['data']['formula'] === null ? null : (string) $event['data']['formula']);
        }

        return $event;
    }

    /**
     * DPP factor check (pure): both parts empty (DPP = full price) or both set with numerator < denominator
     * (e.g. 11 / 12 for PPN 12% on DPP nilai lain).
     *
     * @param array<string, mixed> $data Submitted values.
     *
     * @return array<string, string> Field errors.
     */
    public static function factorErrors(array $data): array
    {
        $num = trim((string) ($data['dpp_numerator'] ?? ''));
        $den = trim((string) ($data['dpp_denominator'] ?? ''));

        if ($num === '' && $den === '') {
            return [];
        }

        if ($num === '' || $den === '') {
            return ['dpp_denominator' => lang('Fields.msg__tax_rate__dpp_both')];
        }

        return ctype_digit($num) && ctype_digit($den) && (int) $num < (int) $den ? [] : ['dpp_numerator' => lang('Fields.msg__tax_rate__dpp_smaller')];
    }

    /**
     * Readable tax label: "PPN 12%", "PPN 12% (DPP 11/12)", with " · formula" when the code has a formula.
     *
     * @param string          $code Tax code.
     * @param string          $rate Rate ("12.00").
     * @param int|string|null $num  DPP factor numerator.
     * @param int|string|null $den  DPP factor denominator.
     * @param string|null     $formula Tax formula (null = default rule).
     *
     * @return string
     */
    public static function label(string $code, string $rate, int|string|null $num = null, int|string|null $den = null, ?string $formula = null): string
    {
        $text = trim($code . ' ' . rtrim(rtrim($rate, '0'), '.') . '%');
        $text = (int) $num > 0 && (int) $den > 0 && (int) $num < (int) $den ? $text . ' (DPP ' . (int) $num . '/' . (int) $den . ')' : $text;

        return TaxFormula::normalize($formula) !== null ? $text . ' · ' . lang('App.taxFormulaShort') : $text;
    }

    /**
     * DPP factors and tax formulas of the tax codes valid on a date (only codes that have one of them).
     *
     * @param string|null $date Y-m-d (default today).
     *
     * @return array<string, array{num: int|null, den: int|null, formula: string|null}>
     */
    public function factorsOn(?string $date = null): array
    {
        $result = [];

        foreach ($this->rowsOn($date) as $code => $row) {
            [$num, $den] = DocumentTotals::factor(['dpp_num' => $row['dpp_numerator'] ?? null, 'dpp_den' => $row['dpp_denominator'] ?? null]);
            $formula    = DocumentTotals::formula(['tax_formula' => $row['formula'] ?? null, 'tax_rate' => $row['rate']]);

            if ($num !== null || $formula !== null) {
                $result[$code] = ['num' => $num, 'den' => $den, 'formula' => $formula];
            }
        }

        return $result;
    }

    /**
     * The valid row per tax code on a date (latest valid_from wins).
     *
     * @param string|null $date Y-m-d (default today).
     *
     * @return array<string, array<string, mixed>>
     */
    public function rowsOn(?string $date = null): array
    {
        $date ??= date('Y-m-d');
        $rows   = $this->where('valid_from <=', $date)
            ->groupStart()->where('valid_to', null)->orWhere('valid_to >=', $date)->groupEnd()
            ->orderBy('code')->orderBy('valid_from', 'DESC')->findAll();
        $result = [];

        foreach ($rows as $row) {
            $result[$row['code']] ??= $row;
        }

        return $result;
    }

    /**
     * Select options with readable labels, e.g. "PPN 11.00% (from 01/04/2022)".
     *
     * @param string $labelColumn Ignored; labels are composed.
     *
     * @return array<int, string>
     */
    public function options(string $labelColumn = 'code'): array
    {
        $options = [];

        foreach ($this->orderBy('code')->orderBy('valid_from', 'DESC')->findAll() as $row) {
            $label = sprintf('%s (from %s', self::label($row['code'], (string) $row['rate'], $row['dpp_numerator'] ?? null, $row['dpp_denominator'] ?? null, $row['formula'] ?? null), date('d/m/Y', strtotime($row['valid_from'])));
            $label .= $row['valid_to'] !== null ? ' to ' . date('d/m/Y', strtotime($row['valid_to'])) . ')' : ')';
            $options[(int) $row['id']] = $label;
        }

        return $options;
    }

    /**
     * Tax codes valid on a date with their rate (one row per code, the latest valid row), for the per-line tax
     * select on document forms.
     *
     * @param string|null $date Y-m-d (default today).
     *
     * @return array<string, string> code => rate ("11.00")
     */
    public function validOn(?string $date = null): array
    {
        return array_map(static fn (array $row): string => (string) $row['rate'], $this->rowsOn($date));
    }

    /**
     * The row for $code valid on $date (default today), or null.
     *
     * @param string      $code Tax code, e.g. 'PPN'.
     * @param string|null $date Y-m-d.
     *
     * @return array<string, mixed>|null
     */
    public function currentFor(string $code, ?string $date = null): ?array
    {
        $date ??= date('Y-m-d');

        return $this->where('code', $code)
            ->where('valid_from <=', $date)
            ->groupStart()->where('valid_to', null)->orWhere('valid_to >=', $date)->groupEnd()
            ->orderBy('valid_from', 'DESC')
            ->first();
    }
}
