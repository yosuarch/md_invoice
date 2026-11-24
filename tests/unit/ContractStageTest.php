<?php

declare(strict_types=1);

use App\Services\ContractStageService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Project payment stages: plan rules, stage line amounts (last stage takes the rest), invoicing order and conditions.
 *
 * @internal
 */
final class ContractStageTest extends CIUnitTestCase
{
    public function testPlanRules(): void
    {
        $ok = [['kind' => 'DOWN_PAYMENT', 'percent' => '20'], ['kind' => 'PROGRESS', 'percent' => '45'], ['kind' => 'PROGRESS', 'percent' => '30'], ['kind' => 'RETENTION', 'percent' => '5']];

        $this->assertSame([], ContractStageService::planErrors($ok, true));
        $this->assertSame(['Contracts.stagesNot100'], ContractStageService::planErrors(array_slice($ok, 0, 3), true));
        $this->assertSame([], ContractStageService::planErrors(array_slice($ok, 0, 3), false)); // a draft may be incomplete
        $this->assertContains('Contracts.downPaymentFirst', ContractStageService::planErrors([['kind' => 'PROGRESS', 'percent' => '50'], ['kind' => 'DOWN_PAYMENT', 'percent' => '50']], true));
        $this->assertContains('Contracts.retentionLast', ContractStageService::planErrors([['kind' => 'RETENTION', 'percent' => '5'], ['kind' => 'PROGRESS', 'percent' => '95']], true));
        $this->assertSame(['Contracts.stagesRequired'], ContractStageService::planErrors([], true));
        $this->assertContains('Contracts.stagePercentInvalid', ContractStageService::planErrors([['kind' => 'PROGRESS', 'percent' => '0']], false));
    }

    public function testLineAmountsLastStageTakesTheRest(): void
    {
        $round = static fn (string $v): string => (string) round((float) $v, 2);
        $lines = ['1000000.00', '333333.33'];

        $dp   = ContractStageService::lineAmounts($lines, '33.33', [], false, $round);
        $last = ContractStageService::lineAmounts($lines, '66.67', $dp, true, $round);

        $this->assertSame(['333300', '111100'], $dp);
        $this->assertSame(['666700.00', '222233.33'], $last);
        $this->assertSame('1333333.33', bcadd(bcadd($dp[0], $dp[1], 2), bcadd($last[0], $last[1], 2), 2));
    }

    public function testInvoiceConditions(): void
    {
        $dp   = ['kind' => 'DOWN_PAYMENT', 'guarantee_reference' => '', 'invoice_id' => null];
        $prog = ['kind' => 'PROGRESS', 'bast_number' => null, 'invoice_id' => null];
        $ret  = ['kind' => 'RETENTION', 'bast_number' => 'BAST/1', 'planned_date' => '2027-06-30', 'invoice_id' => null];

        $this->assertNull(ContractStageService::invoiceBlock($dp, true, true, 'ACTIVE', false, '2026-11-24'));
        $this->assertSame('Contracts.stageNeedsGuarantee', ContractStageService::invoiceBlock($dp, true, true, 'ACTIVE', true, '2026-11-24'));
        $this->assertSame('Contracts.stageNoProject', ContractStageService::invoiceBlock($dp, true, false, 'ACTIVE', false, '2026-11-24'));
        $this->assertSame('Contracts.stagePrevious', ContractStageService::invoiceBlock($prog, false, true, 'ACTIVE', false, '2026-11-24'));
        $this->assertSame('Contracts.stageNeedsBast', ContractStageService::invoiceBlock($prog, true, true, 'ACTIVE', false, '2026-11-24'));
        $this->assertSame('Contracts.stageMaintenance', ContractStageService::invoiceBlock($ret, true, true, 'ACTIVE', false, '2026-11-24'));
        $this->assertNull(ContractStageService::invoiceBlock($ret, true, true, 'COMPLETED', false, '2027-07-01'));
        $this->assertSame('Contracts.stageInvoiced', ContractStageService::invoiceBlock(['invoice_id' => 5] + $dp, true, true, 'ACTIVE', false, '2026-11-24'));
        $this->assertSame('Contracts.stageContractNotActive', ContractStageService::invoiceBlock($dp, true, true, 'TERMINATED', false, '2026-11-24'));
    }
}
