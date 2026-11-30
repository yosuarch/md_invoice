<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CompanyProfileModel;
use App\Libraries\TaxFormula;
use App\Models\TaxRateModel;

/**
 * Live previews for the document forms, computed on the server with the same code that stores the amounts
 * (DocumentTotals, CalcSettings). The browser only sends what was typed and shows the formatted strings returned
 * here (App\Controllers\Api\Calc); it never calculates amounts itself. Nothing is written.
 */
final class CalcPreview
{
    /**
     * Line amounts, hints and totals of an editable item table (proposal / draft invoice).
     *
     * Posted row fields: product_id, variant_id, quantity, unit_price, discount_amount, price_base (EXCL / INCL),
     * tax_code, and the values the line was copied with: orig_tax_code, tax_rate, dpp_num, dpp_den. When the tax code
     * is unchanged the copied rate and factor stay (rule 3); a changed code takes the rate valid on $date.
     *
     * @param array<int|string, mixed> $rows     Posted rows (items[n][field]); keys are kept in the result.
     * @param string                   $shipping Shipping cost typed (invoices), '' = none.
     * @param string                   $date     Document date (Y-m-d) for the tax rates.
     * @param CalcSettings|null        $settings Settings (null = the company's).
     * @param array{customer_id?: int|null, funding_source_id?: int|null} $header School and funding source for the
     *                                  estimated treasurer withholding (no school = none).
     *
     * @return array{lines: array<int|string, array<string, mixed>>, totals: array<string, string|null>, tax_label: string, withholding: array{rows: list<array{label: string, amount: string}>, total: string, net: string}|null}
     */
    public static function lines(array $rows, string $shipping, string $date, ?CalcSettings $settings = null, array $header = []): array
    {
        $s        = $settings ?? CalcSettings::current();
        $taxModel = new TaxRateModel();
        $rates    = $taxModel->validOn($date);
        $factors  = $taxModel->factorsOn($date);
        $profile  = (new CompanyProfileModel())->getProfile();
        $isPkp    = $profile === null || (int) $profile['is_pkp'] === 1;
        $keys     = [];
        $lines    = [];
        $meta     = [];

        foreach ($rows as $key => $row) {
            if (! is_array($row) || ((int) ($row['id'] ?? 0) === 0 && (int) ($row['product_id'] ?? 0) === 0)) {
                continue;
            }

            $code = trim((string) ($row['tax_code'] ?? ''));
            $orig = trim((string) ($row['orig_tax_code'] ?? $code));

            if (! $isPkp || $code === '') {
                [$rate, $num, $den, $formula] = ['0.00', null, null, null];
            } elseif ($code === $orig && is_numeric($row['tax_rate'] ?? null)) {
                $rate       = bcadd((string) $row['tax_rate'], '0', 2);
                [$num, $den] = DocumentTotals::factor($row);
                $formula    = DocumentTotals::formula($row, $rate);
            } else {
                $rate = $rates[$code] ?? '0.00';
                $num  = $factors[$code]['num'] ?? null;
                $den  = $factors[$code]['den'] ?? null;
                $formula = $factors[$code]['formula'] ?? null;
            }

            $incl     = ($row['price_base'] ?? 'EXCL') === 'INCL';
            $quantity = self::decimal($row['quantity'] ?? '', 3);
            $price    = self::decimal($row['unit_price'] ?? '', $incl ? 2 : $s->unitDecimals);
            $discount = self::decimal($row['discount_amount'] ?? '', 2);
            $line     = ['quantity' => $quantity, 'tax_rate' => $rate, 'dpp_num' => $num, 'dpp_den' => $den, 'tax_formula' => $formula];
            $line    += $incl
                ? ['price_base' => 'INCL', 'unit_price_incl' => $price, 'discount_incl' => $discount]
                : ['price_base' => 'EXCL', 'unit_price' => $price, 'discount_amount' => $discount];

            $keys[]  = $key;
            $lines[] = $line;
            $meta[]  = [
                'product_id' => (int) ($row['product_id'] ?? 0),
                'variant_id' => (int) ($row['variant_id'] ?? 0),
                'typed'      => trim((string) ($row['unit_price'] ?? '')) !== '',
                'incl'       => $incl,
                'price'      => $price,
                'discount'   => $discount,
                'quantity'   => $quantity,
                'rate'       => $rate,
                'code'       => $code,
                'num'        => $num,
                'den'        => $den,
                'formula'    => $formula,
                'item_type'  => (string) ($row['item_type'] ?? 'GOODS') === 'SERVICE' ? 'SERVICE' : 'GOODS',
            ];
        }

        $totals  = DocumentTotals::calculate($lines, self::decimal($shipping, 2), $s);
        $minimum = self::minimumPrices($meta);
        $result  = [];
        $labels  = [];

        foreach ($keys as $i => $key) {
            $m      = $meta[$i];
            $amount = $totals['lines'][$i];
            $excl   = $m['incl'] ? DocumentTotals::exclFromIncl($m['price'], $m['rate'], $s, $m['num'], $m['den'], $m['formula']) : $m['price'];
            $hint   = '';

            if (bccomp($m['rate'], '0', 2) !== 0 && $m['typed']) {
                $hint = $m['incl']
                    ? lang('Js.exclShort', [format_price($excl)])
                    : lang('Js.inclShort', [format_idr(DocumentTotals::inclFromExcl($excl, $m['rate'], $s, $m['num'], $m['den'], $m['formula']))]);
                $labels[TaxRateModel::label($m['code'], $m['rate'], $m['num'], $m['den'], $m['formula'])] = true;
            }

            $min   = $minimum[$m['product_id'] . ':' . $m['variant_id']] ?? null;
            $below = null;

            if ($min !== null && bccomp($min, '0', 2) > 0 && bccomp($m['quantity'], '0', 3) > 0) {
                $net = bcdiv(bcsub(bcmul($m['quantity'], $excl, 8), $amount['discount_amount'], 8), $m['quantity'], 8);

                if (bccomp($net, $min, 2) < 0) {
                    $below = lang('Js.belowMin', [format_price($min)]);
                }
            }

            $result[$key] = [
                'line_total' => format_idr($amount['line_total']),
                'negative'   => bccomp($amount['line_total'], '0', 2) < 0,
                'hint'       => $hint,
                'below_min'  => $below,
                'tax_rate'   => $m['rate'],
                'dpp_num'    => $m['num'],
                'dpp_den'    => $m['den'],
                'tax_formula' => $m['formula'],
            ];
        }

        return [
            'lines'       => $result,
            'totals'      => self::formatTotals($totals),
            'tax_label'   => count($labels) === 1 ? (string) array_key_first($labels) : 'PPN',
            'withholding' => self::withholding($header, $meta, $totals, $date),
        ];
    }

    /**
     * Estimated treasurer withholding of the previewed lines, formatted (WithholdingEstimate, rules valid on $date).
     *
     * @param array<string, mixed>       $header customer_id, funding_source_id.
     * @param list<array<string, mixed>> $meta   Line meta (item_type).
     * @param array<string, mixed>       $totals DocumentTotals::calculate() result.
     * @param string                     $date   Y-m-d.
     *
     * @return array{rows: list<array{label: string, amount: string}>, total: string, net: string}|null Null without a school.
     */
    private static function withholding(array $header, array $meta, array $totals, string $date): ?array
    {
        $customerId = (int) ($header['customer_id'] ?? 0);

        if ($customerId <= 0) {
            return null;
        }

        $lines = [];

        foreach ($meta as $i => $m) {
            $lines[] = ['item_type' => $m['item_type'], 'line_total' => $totals['lines'][$i]['line_total'], 'tax_amount' => $totals['lines'][$i]['tax_amount']];
        }

        $funding = (int) ($header['funding_source_id'] ?? 0);
        $wh      = (new WithholdingEstimate())->forDocument(['customer_id' => $customerId, 'funding_source_id' => $funding > 0 ? $funding : null], $lines, $totals['grand_total'], null, $date);

        return [
            'rows'  => array_map(static fn (array $w): array => [
                'label'  => code_label('taxKind', $w['tax_kind']) . ' (' . rtrim(rtrim((string) $w['rate'], '0'), '.') . '%)',
                'amount' => '−' . format_idr($w['amount']),
            ], $wh['rows']),
            'total' => '−' . format_idr($wh['total']),
            'net'   => format_idr($wh['net']),
        ];
    }

    /**
     * Price and discount of one row converted when the price base changes (excl. ↔ incl. tax), as input values.
     *
     * @param array<string, mixed> $row      unit_price, discount_amount, tax_rate, dpp_num, dpp_den, tax_formula.
     * @param string               $to       'INCL' or 'EXCL'.
     * @param CalcSettings|null    $settings Settings (null = the company's).
     *
     * @return array{unit_price: string, discount_amount: string}
     */
    public static function convert(array $row, string $to, ?CalcSettings $settings = null): array
    {
        $s           = $settings ?? CalcSettings::current();
        $rate        = is_numeric($row['tax_rate'] ?? null) ? (string) $row['tax_rate'] : '0';
        [$num, $den] = DocumentTotals::factor($row);
        $formula     = DocumentTotals::formula($row, $rate);
        $price       = trim((string) ($row['unit_price'] ?? ''));
        $discount    = trim((string) ($row['discount_amount'] ?? ''));
        $toIncl      = $to === 'INCL';

        $price = $price === '' ? '' : ($toIncl
            ? DocumentTotals::inclFromExcl(self::decimal($price, 6), $rate, $s, $num, $den, $formula)
            : DocumentTotals::exclFromIncl(self::decimal($price, 2), $rate, $s, $num, $den, $formula));
        $discount = $discount === '' ? '' : ($toIncl
            ? DocumentTotals::inclFromExcl(self::decimal($discount, 2), $rate, $s, $num, $den, $formula)
            : DocumentTotals::excl(self::decimal($discount, 2), $rate, $s, $num, $den, $formula));

        return ['unit_price' => self::input($price), 'discount_amount' => self::input($discount)];
    }

    /**
     * Settings → Tax rates: worked example of a tax code as typed (formula, rate, DPP factor): the tax on
     * Rp 1.000.000 excl. tax and the amount excl. tax of Rp 1.000.000 incl. tax, with the company's rounding.
     *
     * @param array<string, mixed> $row      formula, rate, dpp_numerator, dpp_denominator.
     * @param CalcSettings|null    $settings Settings (null = the company's).
     *
     * @return array{ok: bool, error: string|null, text: string}
     */
    public static function taxFormula(array $row, ?CalcSettings $settings = null): array
    {
        $s       = $settings ?? CalcSettings::current();
        $formula = TaxFormula::normalize(isset($row['formula']) ? (string) $row['formula'] : null);
        $rate    = is_numeric($row['rate'] ?? null) ? bcadd((string) $row['rate'], '0', 2) : '0.00';
        $error   = TaxRateModel::formulaErrors(['formula' => $formula, 'rate' => $rate]);

        if ($error !== []) {
            return ['ok' => false, 'error' => (string) reset($error), 'text' => ''];
        }

        $factor      = TaxRateModel::factorErrors($row) === [] ? DocumentTotals::factor(['dpp_num' => $row['dpp_numerator'] ?? null, 'dpp_den' => $row['dpp_denominator'] ?? null]) : [null, null];
        [$num, $den] = $factor;
        $totals      = DocumentTotals::calculate([['quantity' => '1', 'unit_price' => '1000000', 'discount_amount' => '0', 'tax_rate' => $rate, 'dpp_num' => $num, 'dpp_den' => $den, 'tax_formula' => $formula]], '0', $s);
        $excl        = DocumentTotals::excl('1000000', $rate, $s, $num, $den, $formula);

        return [
            'ok'    => true,
            'error' => null,
            'text'  => lang('Settings.taxFormulaExample', [
                format_idr('1000000'),
                $totals['dpp_total'] !== null ? lang('Settings.taxFormulaDpp', [format_idr($totals['dpp_total'])]) : '',
                format_idr($totals['tax_total']),
                format_idr('1000000'),
                format_idr($excl),
                format_idr(bcsub('1000000', $excl, 2)),
            ]),
        ];
    }

    /**
     * Payment form: cash + withheld taxes against the open balance.
     *
     * @param array<string, mixed>     $invoice  Invoice row.
     * @param string                   $cash     Cash typed.
     * @param list<string>             $withheld Withheld amounts typed.
     *
     * @return array{cash: string, withheld: string, after: string, over: bool}
     */
    public static function payment(array $invoice, string $cash, array $withheld): array
    {
        $cash  = self::decimal($cash, 2);
        $taxes = '0';

        foreach ($withheld as $amount) {
            $taxes = bcadd($taxes, self::decimal((string) $amount, 2), 2);
        }

        $after = bcsub(bcsub(\App\Models\InvoiceModel::balance($invoice), $cash, 2), $taxes, 2);

        return ['cash' => format_idr($cash), 'withheld' => format_idr($taxes), 'after' => format_idr($after), 'over' => bccomp($after, '0', 2) < 0];
    }

    /**
     * Delivery form: split quantities per line against what is left to ship.
     *
     * @param array<int, string>                $remaining Line id => quantity left.
     * @param array<int|string, mixed>          $posted    lines[id][splits][n][quantity].
     *
     * @return array<int, array{label: string, over: bool}>
     */
    public static function deliverySplits(array $remaining, array $posted): array
    {
        $result = [];

        foreach ($remaining as $id => $left) {
            $splits = $posted[$id]['splits'] ?? [];
            $total  = '0';
            $count  = 0;

            foreach (is_array($splits) ? $splits : [] as $split) {
                $count++;
                $total = bcadd($total, self::decimal((string) ($split['quantity'] ?? ''), 3), 3);
            }

            $max         = lang('Deliveries.max', [format_qty($left)]);
            $result[$id] = [
                'label' => $count > 1 ? lang('Js.splitTotal', [format_qty($total), $max]) : $max,
                'over'  => bccomp($total, (string) $left, 3) > 0,
            ];
        }

        return $result;
    }

    /**
     * Payment schedule editor: total of the stage percentages.
     *
     * @param list<string> $percents Percentages typed.
     *
     * @return array{label: string, ok: bool}
     */
    public static function stages(array $percents): array
    {
        $total = '0';

        foreach ($percents as $p) {
            $total = bcadd($total, self::decimal((string) $p, 2), 2);
        }

        $shown = rtrim(rtrim(number_format((float) $total, 2, ',', '.'), '0'), ',');

        return ['label' => lang('Js.stagesTotal', [$shown]), 'ok' => bccomp($total, '100', 2) === 0];
    }

    /**
     * Totals as display strings (amounts with the amount decimals of the settings).
     *
     * @param array<string, mixed> $totals DocumentTotals result.
     *
     * @return array<string, string|null>
     */
    public static function formatTotals(array $totals): array
    {
        $out = [];

        foreach (['subtotal', 'discount_total', 'tax_total', 'shipping_cost', 'grand_total'] as $key) {
            $out[$key] = format_idr($totals[$key] ?? '0');
        }

        $out['dpp_total'] = $totals['dpp_total'] !== null ? format_idr($totals['dpp_total']) : null;

        return $out;
    }

    /**
     * A typed number as a decimal string (invalid or empty = 0), cut to $decimals.
     *
     * @param mixed $value    Typed value.
     * @param int   $decimals Allowed decimals.
     *
     * @return string
     */
    public static function decimal(mixed $value, int $decimals): string
    {
        $value = trim((string) $value);

        if (preg_match('/^\d{1,15}(\.\d+)?$/', $value) !== 1) {
            return '0';
        }

        return bcadd($value, '0', $decimals);
    }

    /**
     * Decimal string for a number input: trailing zeros after 2 decimals removed ("171171.1712", "12345.60").
     *
     * @param string $value Decimal string ('' stays '').
     *
     * @return string
     */
    private static function input(string $value): string
    {
        if ($value === '' || ! str_contains($value, '.')) {
            return $value;
        }

        [$whole, $fraction] = explode('.', $value);

        return $whole . '.' . str_pad(rtrim($fraction, '0'), 2, '0');
    }

    /**
     * Minimum prices (excl. tax) of the rows' products / variants: "productId:variantId" => price.
     *
     * @param list<array{product_id: int, variant_id: int}> $meta Rows.
     *
     * @return array<string, string>
     */
    private static function minimumPrices(array $meta): array
    {
        $ids = array_values(array_unique(array_filter(array_column($meta, 'product_id'))));

        if ($ids === []) {
            return [];
        }

        $db     = db_connect();
        $result = [];

        foreach ($db->table('product_list')->select('id, pl_min_price')->whereIn('id', $ids)->get()->getResultArray() as $p) {
            if ($p['pl_min_price'] !== null) {
                $result[$p['id'] . ':0'] = (string) $p['pl_min_price'];
            }
        }

        foreach ($db->table('product_variant')->select('id, product_id, pv_min_price')->whereIn('product_id', $ids)->where('deleted_at', null)->get()->getResultArray() as $v) {
            $min = $v['pv_min_price'] ?? ($result[$v['product_id'] . ':0'] ?? null);

            if ($min !== null) {
                $result[$v['product_id'] . ':' . $v['id']] = (string) $min;
            }
        }

        return $result;
    }
}
