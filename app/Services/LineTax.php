<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CompanyProfileModel;
use App\Models\TaxRateModel;

/**
 * Tax choices for document lines (Dolibarr style: the product gives the default, each line may choose another rate).
 */
final class LineTax
{
    /**
     * Tax codes valid on a date with their rate, for the per-line select. Empty when the company is not PKP
     * (no PPN is charged: lines are always 0%).
     *
     * @param string|null $date Y-m-d (default today).
     *
     * @return array<string, string> code => rate
     */
    public static function options(?string $date = null): array
    {
        return array_map(static fn (array $c): string => $c['rate'], self::choices($date));
    }

    /**
     * Tax codes valid on a date with rate, DPP factor and label ("PPN 12% (DPP 11/12)"). Empty when not PKP.
     *
     * @param string|null $date Y-m-d (default today).
     *
     * @return array<string, array{rate: string, num: int|null, den: int|null, formula: string|null, label: string}>
     */
    public static function choices(?string $date = null): array
    {
        $profile = (new CompanyProfileModel())->getProfile();

        if ($profile !== null && (int) $profile['is_pkp'] !== 1) {
            return [];
        }

        $result = [];

        foreach ((new TaxRateModel())->rowsOn($date) as $code => $row) {
            if (bccomp((string) $row['rate'], '0', 2) <= 0) {
                continue;
            }

            [$num, $den]   = DocumentTotals::factor(['dpp_num' => $row['dpp_numerator'] ?? null, 'dpp_den' => $row['dpp_denominator'] ?? null]);
            $formula       = DocumentTotals::formula(['tax_formula' => $row['formula'] ?? null, 'tax_rate' => $row['rate']]);
            $result[$code] = [
                'rate'    => (string) $row['rate'],
                'num'     => $num,
                'den'     => $den,
                'formula' => $formula,
                'label'   => TaxRateModel::label($code, (string) $row['rate'], $num, $den, $formula),
            ];
        }

        return $result;
    }
}
