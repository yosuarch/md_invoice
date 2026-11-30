<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\TaxFormula;
use RoundingMode;

/**
 * Line and header totals for item-based documents (proposals, invoices, credit notes).
 * Pure decimal arithmetic with bcmath (never float); rounding R() follows CalcSettings (decimals and mode).
 * Rules (database.md §11.4):
 *
 *   DPP factor f = dpp_num / dpp_den of the tax code (PPN 12% on DPP nilai lain 11/12); no factor = 1, DPP = price
 *   price typed excl. tax:  line_total = R(qty × unit_price − discount),  dpp = R(line_total × f),  tax = R(dpp × rate / 100)
 *   price typed incl. tax:  total_incl = R(qty × unit_price_incl − discount_incl)   (Dolibarr "TTC": exact)
 *                           line_total = R(total_incl × 100 / (100 + rate × f)),  dpp = R(line_total × f),
 *                           tax = total_incl − line_total
 *   tax formula (Settings → Tax rates, App\Libraries\TaxFormula): tax = R(formula(base, dpp, rate)) instead of
 *                           R(dpp × rate / 100); the formula is linear, so incl. tax converts with 1 + formula per rupiah
 *   tax mode TOTAL:         per (rate, factor, formula, price base) group the DPP and the tax are computed once on the
 *                           group total and spread over the lines in proportion (remainder to the largest line)
 *   subtotal = Σ line_total, discount_total = Σ discount (excl. tax), tax_total = Σ tax,
 *   dpp_total = Σ (dpp or line_total) when any line has a factor (else null),
 *   grand_total = subtotal + tax_total (+ R(shipping_cost))
 *
 * The only implementation: the browser shows previews from api/calc/* (App\Controllers\Api\Calc), never its own sums.
 */
final class DocumentTotals
{
    private const SCALE = CalcSettings::SCALE;

    /**
     * Compute line amounts and header totals.
     *
     * @param list<array<string, mixed>> $lines        Lines with quantity, unit_price, discount_amount, tax_rate and
     *                                                 optionally price_base, unit_price_incl, discount_incl, dpp_num, dpp_den.
     * @param numeric-string|int|float   $shippingCost Added to the grand total (invoices, credit notes).
     * @param CalcSettings|null          $settings     Calculation settings (null = the company's settings).
     *
     * @return array{lines: list<array{line_total: string, tax_amount: string, discount_amount: string, dpp_amount: string|null}>, subtotal: string, discount_total: string, tax_total: string, dpp_total: string|null, shipping_cost: string, grand_total: string}
     */
    public static function calculate(array $lines, string|int|float $shippingCost = '0', ?CalcSettings $settings = null): array
    {
        $s      = $settings ?? CalcSettings::current();
        $rows   = [];
        $groups = [];

        foreach (array_values($lines) as $i => $line) {
            $row      = self::lineAmounts($line, $s);
            $rows[$i] = $row;

            if ($s->taxMode === 'TOTAL' && bccomp($row['rate'], '0', 2) !== 0) {
                $groups[$row['rate'] . '|' . $row['num'] . '/' . $row['den'] . '|' . ($row['formula'] ?? '') . '|' . ($row['incl'] ? 'INCL' : 'EXCL')][] = $i;
            }
        }

        foreach ($groups as $key => $indexes) {
            $incl   = str_ends_with($key, 'INCL');
            $first  = $rows[$indexes[0]];
            $rate   = $first['rate'];
            $factor = $first['factor'];
            $formula = $first['formula'];
            $sum    = '0';

            foreach ($indexes as $i) {
                $sum = bcadd($sum, $incl ? $rows[$i]['total_incl'] : $rows[$i]['line_total'], 2);
            }

            $net     = $incl ? self::excl($sum, $rate, $s, $first['num'], $first['den'], $formula) : $sum;
            $dpp     = $factor ? self::dppOf($net, $first['num'], $first['den'], $s) : $net;
            $tax     = $incl ? bcsub($sum, $net, 2) : self::taxOf($net, $dpp, $rate, $formula, $s);
            $weights = array_map(static fn (int $i): string => $incl ? $rows[$i]['total_incl'] : $rows[$i]['line_total'], $indexes);
            $dppPart = $factor ? self::spread($dpp, $weights, $s) : [];

            foreach (self::spread($tax, $weights, $s) as $k => $share) {
                $i                      = $indexes[$k];
                $rows[$i]['tax_amount'] = $share;

                if ($incl) {
                    $rows[$i]['line_total'] = bcsub($rows[$i]['total_incl'], $share, 2);
                }

                if ($factor) {
                    $rows[$i]['dpp_amount'] = $dppPart[$k];
                }
            }
        }

        $result   = ['lines' => []];
        $subtotal = $discounts = $taxes = $dppSum = '0';
        $anyDpp   = false;

        foreach ($rows as $row) {
            $result['lines'][] = ['line_total' => $row['line_total'], 'tax_amount' => $row['tax_amount'], 'discount_amount' => $row['discount'], 'dpp_amount' => $row['dpp_amount']];
            $subtotal          = bcadd($subtotal, $row['line_total'], 2);
            $discounts         = bcadd($discounts, $row['discount'], 2);
            $taxes             = bcadd($taxes, $row['tax_amount'], 2);
            $dppSum            = bcadd($dppSum, $row['dpp_amount'] ?? $row['line_total'], 2);
            $anyDpp            = $anyDpp || $row['dpp_amount'] !== null;
        }

        $shipping                 = $s->round(self::num($shippingCost));
        $result['subtotal']       = bcadd($subtotal, '0', 2);
        $result['discount_total'] = bcadd($discounts, '0', 2);
        $result['tax_total']      = bcadd($taxes, '0', 2);
        $result['dpp_total']      = $anyDpp ? bcadd($dppSum, '0', 2) : null;
        $result['shipping_cost']  = $shipping;
        $result['grand_total']    = bcadd(bcadd($subtotal, $taxes, 2), $shipping, 2);

        return $result;
    }

    /**
     * Whether a line was priced incl. tax (and has the typed price).
     *
     * @param array<string, mixed> $line Line data.
     *
     * @return bool
     */
    public static function isIncl(array $line): bool
    {
        return ($line['price_base'] ?? 'EXCL') === 'INCL' && ($line['unit_price_incl'] ?? null) !== null && $line['unit_price_incl'] !== '';
    }

    /**
     * Amounts of one line (tax per line).
     *
     * @param array<string, mixed> $line Line data.
     * @param CalcSettings         $s    Settings.
     *
     * @return array{incl: bool, rate: string, num: int|null, den: int|null, factor: bool, formula: string|null, total_incl: string, line_total: string, tax_amount: string, discount: string, dpp_amount: string|null}
     */
    private static function lineAmounts(array $line, CalcSettings $s): array
    {
        $qty          = self::num($line['quantity'] ?? 0);
        $rate         = bcadd(self::num($line['tax_rate'] ?? 0), '0', 2);
        [$num, $den]  = self::factor($line);
        $factor       = $num !== null;
        $formula      = self::formula($line, $rate);

        if (self::isIncl($line)) {
            $discountIncl = ($line['discount_incl'] ?? null) !== null && $line['discount_incl'] !== ''
                ? self::num($line['discount_incl'])
                : self::inclFromExcl(self::num($line['discount_amount'] ?? 0), $rate, $s, $num, $den, $formula); // lines saved before discount_incl existed
            $totalIncl = $s->round(bcsub(bcmul($qty, self::num($line['unit_price_incl']), self::SCALE), $discountIncl, self::SCALE));
            $lineTotal = self::excl($totalIncl, $rate, $s, $num, $den, $formula);

            return [
                'incl'       => true,
                'rate'       => $rate,
                'num'        => $num,
                'den'        => $den,
                'factor'     => $factor,
                'formula'    => $formula,
                'total_incl' => $totalIncl,
                'line_total' => $lineTotal,
                'tax_amount' => bcsub($totalIncl, $lineTotal, 2),
                'discount'   => self::excl($discountIncl, $rate, $s, $num, $den, $formula),
                'dpp_amount' => $factor ? self::dppOf($lineTotal, $num, $den, $s) : null,
            ];
        }

        $discount  = $s->round(self::num($line['discount_amount'] ?? 0));
        $lineTotal = $s->round(bcsub(bcmul($qty, self::num($line['unit_price'] ?? 0), self::SCALE), $discount, self::SCALE));
        $dpp       = $factor ? self::dppOf($lineTotal, $num, $den, $s) : null;
        $taxAmount = self::taxOf($lineTotal, $dpp ?? $lineTotal, $rate, $formula, $s);

        return [
            'incl'       => false,
            'rate'       => $rate,
            'num'        => $num,
            'den'        => $den,
            'factor'     => $factor,
            'formula'    => $formula,
            'total_incl' => bcadd($lineTotal, $taxAmount, 2),
            'line_total' => $lineTotal,
            'tax_amount' => $taxAmount,
            'discount'   => $discount,
            'dpp_amount' => $dpp,
        ];
    }

    /**
     * Tax of an amount excl. tax: R(dpp × rate / 100), or R(formula) when the tax code has a formula.
     *
     * @param string       $base    Amount excl. tax.
     * @param string       $dpp     Tax base (DPP; = $base without a factor).
     * @param string       $rate    Rate in percent.
     * @param string|null  $formula Tax formula of the line (null = default rule).
     * @param CalcSettings $s       Settings.
     *
     * @return string
     */
    public static function taxOf(string $base, string $dpp, string $rate, ?string $formula, CalcSettings $s): string
    {
        return $s->round($formula !== null
            ? TaxFormula::evaluate($formula, $base, $dpp, $rate)
            : bcdiv(bcmul($dpp, $rate, self::SCALE), '100', self::SCALE));
    }

    /**
     * Tax formula of a line (tax_formula), or null for the default rule (none, invalid, or no rate).
     *
     * @param array<string, mixed> $line Line data.
     * @param string|null          $rate Rate (null = read from the line).
     *
     * @return string|null
     */
    public static function formula(array $line, ?string $rate = null): ?string
    {
        $formula = TaxFormula::normalize(isset($line['tax_formula']) ? (string) $line['tax_formula'] : null);
        $rate  ??= self::num($line['tax_rate'] ?? 0);

        return $formula !== null && bccomp($rate, '0', 2) > 0 && TaxFormula::validate($formula) === null ? $formula : null;
    }

    /**
     * DPP factor of a line: [numerator, denominator], or [null, null] when the DPP is the full price (no factor,
     * invalid values, or numerator = denominator).
     *
     * @param array<string, mixed> $line Line data (dpp_num, dpp_den).
     *
     * @return array{0: int|null, 1: int|null}
     */
    public static function factor(array $line): array
    {
        $num = (int) ($line['dpp_num'] ?? 0);
        $den = (int) ($line['dpp_den'] ?? 0);

        return $num > 0 && $den > 0 && $num < $den ? [$num, $den] : [null, null];
    }

    /**
     * DPP nilai lain of an amount: R(amount × num / den).
     *
     * @param string       $amount Amount excl. tax.
     * @param int          $num    Numerator.
     * @param int          $den    Denominator.
     * @param CalcSettings $s      Settings.
     *
     * @return string
     */
    public static function dppOf(string $amount, int $num, int $den, CalcSettings $s): string
    {
        return $s->round(bcdiv(bcmul($amount, (string) $num, self::SCALE), (string) $den, self::SCALE));
    }

    /**
     * amount × 100 × den / (100 × den + rate × num): the part excl. tax of an amount incl. tax (unrounded). Without a
     * factor (num = den = 1) this is amount × 100 / (100 + rate).
     *
     * @param string   $amount Amount incl. tax.
     * @param string   $rate   Rate in percent.
     * @param int|null $num    Factor numerator (null = 1).
     * @param int|null $den    Factor denominator (null = 1).
     * @param string|null $formula Tax formula (null = rate × factor).
     *
     * @return string
     */
    private static function exclRaw(string $amount, string $rate, ?int $num, ?int $den, ?string $formula = null): string
    {
        if ($formula !== null) {
            return bcdiv($amount, bcadd('1', TaxFormula::coefficient($formula, $rate, $num, $den), self::SCALE), self::SCALE);
        }

        $num ??= 1;
        $den ??= 1;
        $base = bcmul('100', (string) $den, 0);

        return bcdiv(bcmul($amount, $base, self::SCALE), bcadd($base, bcmul($rate, (string) $num, self::SCALE), self::SCALE), self::SCALE);
    }

    /**
     * amount × (100 × den + rate × num) / (100 × den): an amount excl. tax with the tax added (unrounded).
     *
     * @param string   $amount Amount excl. tax.
     * @param string   $rate   Rate in percent.
     * @param int|null $num    Factor numerator (null = 1).
     * @param int|null $den    Factor denominator (null = 1).
     * @param string|null $formula Tax formula (null = rate × factor).
     *
     * @return string
     */
    private static function inclRaw(string $amount, string $rate, ?int $num, ?int $den, ?string $formula = null): string
    {
        if ($formula !== null) {
            return bcmul($amount, bcadd('1', TaxFormula::coefficient($formula, $rate, $num, $den), self::SCALE), self::SCALE);
        }

        $num ??= 1;
        $den ??= 1;
        $base = bcmul('100', (string) $den, 0);

        return bcdiv(bcmul($amount, bcadd($base, bcmul($rate, (string) $num, self::SCALE), self::SCALE), self::SCALE), $base, self::SCALE);
    }

    /**
     * Spread an amount over lines in proportion to their weights, in steps of the amount decimals; the remainder
     * goes to the line with the largest weight. The shares add up exactly to $amount.
     *
     * @param string       $amount  Amount to spread (rounded to the amount decimals).
     * @param list<string> $weights Weights (>= 0).
     * @param CalcSettings $s       Settings.
     *
     * @return list<string> Shares (2 decimals), same order as $weights.
     */
    public static function spread(string $amount, array $weights, CalcSettings $s): array
    {
        $step   = $s->step();
        $units  = bcdiv($amount, $step, 0);
        $total  = '0';
        $max    = 0;
        $shares = [];

        foreach ($weights as $k => $w) {
            $total = bcadd($total, $w, 2);

            if (bccomp($w, $weights[$max], 2) > 0) {
                $max = $k;
            }
        }

        $given = '0';

        foreach ($weights as $k => $w) {
            $share      = bccomp($total, '0', 2) === 0 ? '0' : bcdiv(bcmul($units, $w, 2), $total, 0);
            $shares[$k] = $share;
            $given      = bcadd($given, $share, 0);
        }

        if ($shares !== []) {
            $shares[$max] = bcadd($shares[$max], bcsub($units, $given, 0), 0);
        }

        return array_map(static fn (string $u): string => bcmul($u, $step, 2), $shares);
    }

    /**
     * Gross amount of a line before discount: qty × unit_price (2 decimals, half up), used to validate discounts.
     *
     * @param numeric-string|int|float $quantity  Quantity.
     * @param numeric-string|int|float $unitPrice Unit price.
     *
     * @return string
     */
    public static function gross(string|int|float $quantity, string|int|float $unitPrice): string
    {
        return self::round2(bcmul(self::num($quantity), self::num($unitPrice), self::SCALE));
    }

    /**
     * Unit price excl. tax from a unit price incl. tax: price × 100 / (100 + rate × factor), rounded to the unit
     * decimals (6-decimal string).
     *
     * @param numeric-string|int|float $priceIncl Price including tax.
     * @param numeric-string|int|float $rate      Tax rate in percent.
     * @param CalcSettings|null        $settings  Settings (null = the company's).
     * @param int|null                 $num       DPP factor numerator (null = no factor).
     * @param int|null                 $den       DPP factor denominator.
     * @param string|null              $formula   Tax formula of the code (null = default rule).
     *
     * @return string
     */
    public static function exclFromIncl(string|int|float $priceIncl, string|int|float $rate, ?CalcSettings $settings = null, ?int $num = null, ?int $den = null, ?string $formula = null): string
    {
        $s = $settings ?? CalcSettings::current();

        return $s->roundUnit(self::exclRaw(self::num($priceIncl), self::num($rate), $num, $den, TaxFormula::normalize($formula)));
    }

    /**
     * Amount excl. tax from an amount incl. tax, rounded to the amount decimals (discounts, totals).
     *
     * @param numeric-string|int|float $amountIncl Amount including tax.
     * @param numeric-string|int|float $rate       Tax rate in percent.
     * @param CalcSettings|null        $settings   Settings (null = the company's).
     * @param int|null                 $num        DPP factor numerator (null = no factor).
     * @param int|null                 $den        DPP factor denominator.
     * @param string|null              $formula    Tax formula of the code (null = default rule).
     *
     * @return string 2-decimal string.
     */
    public static function excl(string|int|float $amountIncl, string|int|float $rate, ?CalcSettings $settings = null, ?int $num = null, ?int $den = null, ?string $formula = null): string
    {
        $s = $settings ?? CalcSettings::current();

        return $s->round(self::exclRaw(self::num($amountIncl), self::num($rate), $num, $den, TaxFormula::normalize($formula)));
    }

    /**
     * Amount incl. tax from an amount excl. tax: amount × (100 + rate × factor) / 100, rounded to the amount decimals.
     *
     * @param numeric-string|int|float $priceExcl Amount excluding tax.
     * @param numeric-string|int|float $rate      Tax rate in percent.
     * @param CalcSettings|null        $settings  Settings (null = the company's).
     * @param int|null                 $num       DPP factor numerator (null = no factor).
     * @param int|null                 $den       DPP factor denominator.
     * @param string|null              $formula   Tax formula of the code (null = default rule).
     *
     * @return string 2-decimal string.
     */
    public static function inclFromExcl(string|int|float $priceExcl, string|int|float $rate, ?CalcSettings $settings = null, ?int $num = null, ?int $den = null, ?string $formula = null): string
    {
        $s = $settings ?? CalcSettings::current();

        return $s->round(self::inclRaw(self::num($priceExcl), self::num($rate), $num, $den, TaxFormula::normalize($formula)));
    }

    /**
     * Round half away from zero to 2 decimals.
     *
     * @param string $value Decimal string.
     *
     * @return string e.g. "1234.57"
     */
    public static function round2(string $value): string
    {
        return bcround($value, 2, RoundingMode::HalfAwayFromZero);
    }

    /**
     * Normalize a number to a bcmath-compatible decimal string.
     *
     * @param mixed $value Number or numeric string ('' and null become 0).
     *
     * @return string
     */
    public static function num(mixed $value): string
    {
        if (is_float($value)) {
            $value = number_format($value, self::SCALE, '.', '');
        }

        $value = trim((string) ($value ?? ''));

        return is_numeric($value) ? $value : '0';
    }
}
