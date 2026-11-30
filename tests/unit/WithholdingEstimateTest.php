<?php

declare(strict_types=1);

use App\Services\ContractService;
use App\Services\ContractStageService;
use App\Services\CreditNoteService;
use App\Services\WithholdingCalculator;
use App\Services\WithholdingEstimate;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Estimated treasurer withholding on proposals / SPK / contracts (pure parts) and the display amounts that were
 * moved out of the views (server-side calculation).
 *
 * @internal
 */
final class WithholdingEstimateTest extends CIUnitTestCase
{
    /**
     * Seeded rules (database.md §8a), valid from 2025-01-01.
     *
     * @return list<array<string, mixed>>
     */
    private function rules(): array
    {
        $base = ['id' => 0, 'umkm_rate' => null, 'threshold' => '0', 'threshold_basis' => 'DPP', 'skip_for_bos' => 0, 'requires_pkp' => 0, 'regulation' => null, 'is_active' => 1];

        return [
            ['id' => 1, 'code' => 'PPN_COLLECT_GOV', 'name' => 'PPN collected', 'tax_kind' => 'PPN', 'base' => 'PPN', 'item_type' => 'ALL', 'customer_status' => 'PUBLIC', 'rate' => '100', 'threshold' => '2000000', 'threshold_basis' => 'GROSS', 'requires_pkp' => 1] + $base,
            ['id' => 2, 'code' => 'PPH22_GOV', 'name' => 'PPh 22', 'tax_kind' => 'PPH22', 'base' => 'DPP', 'item_type' => 'GOODS', 'customer_status' => 'PUBLIC', 'rate' => '1.5', 'umkm_rate' => '0.5', 'threshold' => '2000000', 'skip_for_bos' => 1] + $base,
            ['id' => 3, 'code' => 'PPH23_SERVICE', 'name' => 'PPh 23', 'tax_kind' => 'PPH23', 'base' => 'DPP', 'item_type' => 'SERVICE', 'customer_status' => 'ALL', 'rate' => '2', 'umkm_rate' => '0.5'] + $base,
        ];
    }

    public function testSummaryGivesTotalAndNet(): void
    {
        $rows = (new WithholdingCalculator())->calculate(
            $this->rules(),
            [['item_type' => 'GOODS', 'line_total' => '10000000', 'tax_amount' => '1100000']],
            ['school_status' => 'PUBLIC'],
            ['is_bos' => false],
            ['is_pkp' => true, 'has_umkm_certificate' => false],
        );
        $s = WithholdingEstimate::summary($rows, '11100000');

        $this->assertCount(2, $s['rows']);
        $this->assertSame('1250000.00', $s['total']);  // PPN 1.100.000 + PPh 22 150.000
        $this->assertSame('9850000.00', $s['net']);
        $this->assertSame('11100000.00', $s['gross']);
    }

    public function testBosFundsSkipPph22(): void
    {
        $rows = (new WithholdingCalculator())->calculate(
            $this->rules(),
            [['item_type' => 'GOODS', 'line_total' => '10000000', 'tax_amount' => '1100000']],
            ['school_status' => 'PUBLIC'],
            ['is_bos' => true],
            ['is_pkp' => true, 'has_umkm_certificate' => false],
        );

        $this->assertSame(['PPN'], array_column($rows, 'tax_kind'));
    }

    public function testStoredTotalWinsForIssuedInvoices(): void
    {
        $s = WithholdingEstimate::summary([], '1000000', '20000');

        $this->assertSame('20000.00', $s['total']);
        $this->assertSame('980000.00', $s['net']);
    }

    public function testTaxAmountsAreSpreadOverSnapshotLines(): void
    {
        $lines = WithholdingEstimate::withTaxAmounts([
            ['item_type' => 'GOODS', 'line_total' => '3000000', 'tax_rate' => '11'],
            ['item_type' => 'SERVICE', 'line_total' => '1000000', 'tax_rate' => '11'],
            ['item_type' => 'GOODS', 'line_total' => '500000', 'tax_rate' => '0'],
        ], '440000.00');

        $this->assertSame(['330000.00', '110000.00', '0.00'], array_column($lines, 'tax_amount'));

        // Lines that already carry a tax amount stay as they are.
        $kept = WithholdingEstimate::withTaxAmounts([['line_total' => '100', 'tax_amount' => '7.00', 'tax_rate' => '11']], '11.00');
        $this->assertSame('7.00', $kept[0]['tax_amount']);
    }

    public function testStagePlanAmounts(): void
    {
        $stages = [['id' => 1, 'percent' => '30'], ['id' => 2, 'percent' => '65'], ['id' => 3, 'percent' => '5']];
        $plan   = ContractStageService::planAmounts('1000000.01', $stages, new \App\Services\CalcSettings());

        $this->assertTrue($plan['complete']);
        $this->assertSame('100.00', $plan['percent_total']);
        $this->assertSame(['1' => '300000.00', '2' => '650000.01', '3' => '50000.00'], array_map('strval', $plan['amounts']));
        $this->assertSame('1000000.01', bcadd(bcadd($plan['amounts'][1], $plan['amounts'][2], 2), $plan['amounts'][3], 2));

        $none = ContractStageService::planAmounts(null, [['id' => 4, 'percent' => '50']]);
        $this->assertFalse($none['complete']);
        $this->assertNull($none['amounts'][4]);
    }

    public function testContractValueBars(): void
    {
        $u = ContractService::withBars(['ceiling' => '1000000', 'approved' => '700000', 'negotiating' => '500000']);
        $this->assertSame(70.0, $u['bar_approved']);
        $this->assertSame(30.0, $u['bar_negotiating']); // capped so both together stay at 100 %

        $u = ContractService::withBars(['ceiling' => null, 'approved' => '1', 'negotiating' => '1']);
        $this->assertSame(0.0, $u['bar_approved']);
    }

    public function testPositive(): void
    {
        $this->assertSame('2.500', CreditNoteService::positive('2.500', 3));
        $this->assertSame('0.000', CreditNoteService::positive('-1.000', 3));
    }
}
