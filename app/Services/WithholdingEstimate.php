<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CompanyProfileModel;
use App\Models\ContractPriceModel;
use App\Models\CustomerModel;
use App\Models\FundingSourceModel;
use App\Models\TaxRateModel;
use App\Models\TaxWithholdingRuleModel;

/**
 * Expected treasurer withholding / collection (PPN collected by the treasurer, PPh 22 / 23 / final UMKM) of a
 * document, from the rules valid on its date (tax_withholding_rule, App\Services\WithholdingCalculator), and the
 * expected net amount the store receives. Used for invoices (stored when issued, database.md §11.7a) and as an
 * **estimate** on proposals, SPK, SPK addenda, contracts and the document forms (never stored: shown as
 * "Perkiraan" / "Estimate"). All amounts are computed here on the server; views only format them.
 */
final class WithholdingEstimate
{
    /** @var array<string, list<array<string, mixed>>> Rules per date (per request). */
    private array $rules = [];

    /** @var array<string, mixed>|null|false Company profile (false = not loaded yet). */
    private array|null|false $profile = false;

    /**
     * Expected withholding rows for document lines.
     *
     * @param int|null                   $customerId      Customer (null = none: no rows).
     * @param int|null                   $fundingSourceId Funding source (null = unknown, not BOS).
     * @param list<array<string, mixed>> $lines           Lines with item_type, line_total, tax_amount.
     * @param string                     $date            Y-m-d: rules valid on this date.
     *
     * @return list<array{rule_id: int, rule_code: string, tax_kind: string, description: string, base_amount: string, rate: string, amount: string, regulation: ?string}>
     */
    public function forLines(?int $customerId, ?int $fundingSourceId, array $lines, string $date): array
    {
        if ($customerId === null || $customerId <= 0 || $lines === []) {
            return [];
        }

        $customer = (new CustomerModel())->withDeleted()->find($customerId);
        $funding  = $fundingSourceId ? (new FundingSourceModel())->withDeleted()->find($fundingSourceId) : null;
        $profile  = $this->profile();

        return (new WithholdingCalculator())->calculate(
            $this->rules[$date] ??= (new TaxWithholdingRuleModel())->validOn($date),
            array_map(static fn (array $l): array => [
                'item_type'  => ($l['item_type'] ?? 'GOODS') === 'SERVICE' ? 'SERVICE' : 'GOODS',
                'line_total' => (string) ($l['line_total'] ?? '0'),
                'tax_amount' => (string) ($l['tax_amount'] ?? '0'),
            ], $lines),
            ['school_status' => $customer['school_status'] ?? null],
            ['is_bos' => (bool) ($funding['is_bos'] ?? false)],
            [
                'is_pkp'               => $profile === null || (int) $profile['is_pkp'] === 1,
                'has_umkm_certificate' => CompanyProfileModel::hasValidUmkmCertificate($profile, $date),
            ],
        );
    }

    /**
     * Rows, total and net amount for display (pure).
     *
     * @param list<array<string, mixed>> $rows       Withholding rows (calculate() output or stored invoice_withholding).
     * @param string                     $grandTotal Document total incl. PPN.
     * @param string|null                $total      Stored total (issued invoices), null = sum of the rows.
     *
     * @return array{rows: list<array<string, mixed>>, total: string, net: string, gross: string}
     */
    public static function summary(array $rows, string $grandTotal, ?string $total = null): array
    {
        $total ??= WithholdingCalculator::total($rows);
        $gross   = bcadd(DocumentTotals::num($grandTotal), '0', 2);

        return ['rows' => array_values($rows), 'total' => bcadd($total, '0', 2), 'net' => bcsub($gross, $total, 2), 'gross' => $gross];
    }

    /**
     * Estimate for a proposal: rules of today while it is a draft / in negotiation, else of the day of its last
     * status change (a sent or approved proposal keeps printing the same estimate).
     *
     * @param array<string, mixed>       $proposal Proposal row with status_code, customer_id, funding_source_id, grand_total.
     * @param list<array<string, mixed>> $items    Proposal lines.
     *
     * @return array{rows: list<array<string, mixed>>, total: string, net: string, gross: string}
     */
    public function forProposal(array $proposal, array $items): array
    {
        $open = in_array($proposal['status_code'] ?? '', [ProposalWorkflow::DRAFT, ProposalWorkflow::UNDER_REVIEW], true);
        $date = ! $open && ! empty($proposal['status_updated_at']) ? substr((string) $proposal['status_updated_at'], 0, 10) : date('Y-m-d');

        return $this->forDocument($proposal, $items, (string) $proposal['grand_total'], $proposal['tax_total'] ?? null, $date);
    }

    /**
     * Estimate for lines of a document version (SPK revision, addendum revision, draft invoice, form preview).
     *
     * @param array<string, mixed>       $header     customer_id, funding_source_id.
     * @param list<array<string, mixed>> $items      Lines (item_type, line_total; tax_amount when known).
     * @param string                     $grandTotal Total incl. PPN.
     * @param string|null                $taxTotal   Tax total (spread over lines that have no tax_amount, e.g. revision snapshots).
     * @param string                     $date       Y-m-d.
     *
     * @return array{rows: list<array<string, mixed>>, total: string, net: string, gross: string}
     */
    public function forDocument(array $header, array $items, string $grandTotal, ?string $taxTotal, string $date): array
    {
        $rows = $this->forLines(
            isset($header['customer_id']) ? (int) $header['customer_id'] : null,
            ! empty($header['funding_source_id']) ? (int) $header['funding_source_id'] : null,
            self::withTaxAmounts($items, $taxTotal),
            $date,
        );

        return self::summary($rows, $grandTotal);
    }

    /**
     * Estimate for a customer contract with a value: the value (incl. PPN) split into DPP and PPN with the current
     * PPN code (rate, DPP factor, formula); lines are services when all agreed prices are services, else goods.
     * The exact estimate of each order is on its proposal.
     *
     * @param array<string, mixed> $contract Contract row (party_type, customer_id, funding_source_id, budget_ceiling, contract_date, status).
     *
     * @return array{rows: list<array<string, mixed>>, total: string, net: string, gross: string}|null Null when not applicable.
     */
    public function forContract(array $contract): ?array
    {
        if (($contract['party_type'] ?? '') !== 'CUSTOMER' || empty($contract['customer_id']) || $contract['budget_ceiling'] === null || $contract['budget_ceiling'] === '') {
            return null;
        }

        $date    = $contract['status'] !== 'DRAFT' && ! empty($contract['contract_date']) ? (string) $contract['contract_date'] : date('Y-m-d');
        $profile = $this->profile();
        $line    = ['quantity' => '1', 'price_base' => 'INCL', 'unit_price_incl' => (string) $contract['budget_ceiling'], 'discount_incl' => '0', 'tax_rate' => '0'];

        if ($profile === null || (int) $profile['is_pkp'] === 1) {
            $ppn = (new TaxRateModel())->currentFor('PPN', $date);

            if ($ppn !== null) {
                $line['tax_rate']    = (string) $ppn['rate'];
                $line['dpp_num']     = $ppn['dpp_numerator'] ?? null;
                $line['dpp_den']     = $ppn['dpp_denominator'] ?? null;
                $line['tax_formula'] = $ppn['formula'] ?? null;
            }
        }

        $totals = DocumentTotals::calculate([$line]);
        $types  = array_unique(array_column((new ContractPriceModel())->forContract((int) $contract['id']), 'pl_type'));
        $type   = $types === ['SERVICE'] ? 'SERVICE' : 'GOODS';

        return $this->forDocument(
            $contract,
            [['item_type' => $type, 'line_total' => $totals['lines'][0]['line_total'], 'tax_amount' => $totals['lines'][0]['tax_amount']]],
            $totals['grand_total'],
            null,
            $date,
        );
    }

    /**
     * Lines with a tax amount: lines that lack one (revision snapshots) share the document's tax total in
     * proportion to line total × rate (pure; amounts in 2 decimals, the shares add up to the tax total).
     *
     * @param list<array<string, mixed>> $items    Lines.
     * @param string|null                $taxTotal Tax total of the document (null = leave the lines as they are).
     *
     * @return list<array<string, mixed>>
     */
    public static function withTaxAmounts(array $items, ?string $taxTotal): array
    {
        $items = array_values($items);

        if ($taxTotal === null || array_filter($items, static fn (array $i): bool => ! isset($i['tax_amount'])) === []) {
            return $items;
        }

        $weights = array_map(static fn (array $i): string => bcmul(DocumentTotals::num($i['line_total'] ?? 0), DocumentTotals::num($i['tax_rate'] ?? 0), 4), $items);

        if (array_filter($weights, static fn (string $w): bool => bccomp($w, '0', 4) > 0) === []) {
            return array_map(static fn (array $i): array => $i + ['tax_amount' => '0.00'], $items);
        }

        $shares = DocumentTotals::spread(bcadd(DocumentTotals::num($taxTotal), '0', 2), $weights, new CalcSettings());

        foreach ($items as $k => $item) {
            $items[$k]['tax_amount'] = $shares[$k];
        }

        return $items;
    }

    /**
     * @return array<string, mixed>|null Company profile (cached).
     */
    private function profile(): ?array
    {
        if ($this->profile === false) {
            $this->profile = (new CompanyProfileModel())->getProfile();
        }

        return $this->profile;
    }
}
