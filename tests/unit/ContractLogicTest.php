<?php

declare(strict_types=1);

use App\Models\ContractModel;
use App\Services\ContractService;
use App\Services\NotificationService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Contract rules (compliance.md §6): state money, fiscal year, exclusivity, activation, ceiling, splitting notice.
 *
 * @internal
 */
final class ContractLogicTest extends CIUnitTestCase
{
    private const STATE = ['BOSP', 'BOS_MADRASAH', 'BOS_REGIONAL', 'APBD', 'APBN'];

    public function testStateMoney(): void
    {
        $this->assertTrue(ContractService::isStateFunded('BOSP', 'PRIVATE', self::STATE));
        $this->assertFalse(ContractService::isStateFunded('FOUNDATION', 'PUBLIC', self::STATE)); // the funding source decides
        $this->assertTrue(ContractService::isStateFunded(null, 'PUBLIC', self::STATE));            // public school, unknown source
        $this->assertFalse(ContractService::isStateFunded(null, 'PRIVATE', self::STATE));
        $this->assertFalse(ContractService::isStateFunded(null, null, self::STATE));               // company
    }

    public function testHeaderRules(): void
    {
        $this->assertSame([], ContractService::headerErrors(['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'exclusive' => 0], true));
        $this->assertSame(['end_date' => 'Contracts.endBeforeStart'], ContractService::headerErrors(['start_date' => '2026-05-01', 'end_date' => '2026-04-01'], false));
        $this->assertSame(['end_date' => 'Contracts.stateFiscalYear'], ContractService::headerErrors(['start_date' => '2026-06-01', 'end_date' => '2027-05-31'], true));
        $this->assertSame([], ContractService::headerErrors(['start_date' => '2026-06-01', 'end_date' => '2027-05-31', 'exclusive' => 1], false)); // private: multi-year and exclusive allowed
        $this->assertSame(['exclusive' => 'Contracts.stateNoExclusive'], ContractService::headerErrors(['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'exclusive' => 1], true));
    }

    public function testActivationNeeds(): void
    {
        $base = ['procurement_reference' => '', 'client_signatory_name' => 'a', 'store_signatory_name' => 'b', 'end_date' => '2026-12-31'];

        $this->assertSame(['procurement_reference' => 'Contracts.needProcurementReference'], ContractService::activationErrors($base, true, '2026-11-24'));
        $this->assertSame([], ContractService::activationErrors($base, false, '2026-11-24'));
        $this->assertArrayHasKey('end_date', ContractService::activationErrors(['end_date' => '2026-11-01'] + $base, false, '2026-11-24'));
        $this->assertArrayHasKey('client_signatory_name', ContractService::activationErrors(['client_signatory_name' => ' '] + $base, false, '2026-11-24'));
    }

    public function testCeiling(): void
    {
        $this->assertTrue(ContractService::fitsCeiling('100000000.00', '60000000.00', '40000000.00'));
        $this->assertFalse(ContractService::fitsCeiling('100000000.00', '60000000.00', '40000000.01'));
    }

    public function testCloseOrders(): void
    {
        $pairs = ContractService::closeOrders([
            ['id' => 3, 'date' => '2026-03-20 10:00:00'],
            ['id' => 1, 'date' => '2026-03-01 09:00:00'],
            ['id' => 2, 'date' => '2026-03-10 09:00:00'],
            ['id' => 4, 'date' => '2026-05-01 09:00:00'],
        ], 14);

        $this->assertSame([[1, 2], [2, 3]], $pairs);
    }

    public function testDisplayStatusAndNumber(): void
    {
        $this->assertSame('EXPIRED', ContractModel::displayStatus(['status' => 'ACTIVE', 'end_date' => '2026-01-31'], '2026-02-01'));
        $this->assertSame('ACTIVE', ContractModel::displayStatus(['status' => 'ACTIVE', 'end_date' => '2026-02-01'], '2026-02-01'));
        $this->assertSame('COMPLETED', ContractModel::displayStatus(['status' => 'COMPLETED', 'end_date' => '2026-01-31'], '2026-02-01'));
        $this->assertSame('KTR/2026/11/0001', ContractModel::displayNumber(['id' => 1, 'contract_number' => 'KTR/2026/11/0001']));
    }

    public function testWhoMayApprove(): void
    {
        $approve = NotificationService::groupsWith('contracts.approve', config('AuthGroups')->matrix);
        sort($approve);

        $this->assertSame(['app_admin', 'management'], $approve);
    }

    public function testAgreedPriceVariantBeforeProduct(): void
    {
        $map = ['7:0' => '100000.000000', '7:3' => '120000.000000'];

        $this->assertSame('120000.000000', ContractService::agreedPrice($map, 7, 3));
        $this->assertSame('100000.000000', ContractService::agreedPrice($map, 7, 4)); // other variant: product price
        $this->assertSame('100000.000000', ContractService::agreedPrice($map, 7, null));
        $this->assertNull(ContractService::agreedPrice($map, 8, null));
    }

    public function testCallOffLinesNotAboveAgreedPrice(): void
    {
        $map   = ['7:0' => '100000.000000'];
        $lines = [
            ['product_id' => 7, 'variant_id' => null, 'quantity' => '10.000', 'unit_price' => '100000.000000', 'discount_amount' => '0.00'],      // equal: ok
            ['product_id' => 7, 'variant_id' => null, 'quantity' => '10.000', 'unit_price' => '105000.000000', 'discount_amount' => '50000.00'],  // net 100.000: ok
            ['product_id' => 7, 'variant_id' => null, 'quantity' => '10.000', 'unit_price' => '101000.000000', 'discount_amount' => '0.00'],      // above
            ['product_id' => 9, 'variant_id' => null, 'quantity' => '1.000', 'unit_price' => '999999.000000', 'discount_amount' => '0.00'],       // not on the list
        ];

        $this->assertSame(['items.3' => '100000.000000'], ContractService::priceViolations($map, $lines));
    }

    public function testRemindersDueOnceEach(): void
    {
        $c = ['status' => 'ACTIVE', 'end_date' => '2026-12-10', 'reminded_expiry_on' => null, 'reminded_80_on' => null, 'reminded_100_on' => null];

        $this->assertSame(['expiry'], ContractService::remindersDue($c, 10.0, '2026-11-24', 30, 80));
        $this->assertSame([], ContractService::remindersDue($c, 10.0, '2026-10-01', 30, 80));                     // not yet within 30 days
        $this->assertSame(['expiry', 'warn'], ContractService::remindersDue($c, 85.0, '2026-11-24', 30, 80));
        $this->assertSame(['full'], ContractService::remindersDue(['reminded_expiry_on' => '2026-11-20'] + $c, 100.0, '2026-11-24', 30, 80));
        $this->assertSame([], ContractService::remindersDue(['reminded_expiry_on' => '2026-11-20', 'reminded_80_on' => '2026-11-20'] + $c, 90.0, '2026-11-24', 30, 80)); // already sent
        $this->assertSame([], ContractService::remindersDue(['status' => 'APPROVED'] + $c, 100.0, '2026-11-24', 30, 80)); // only active contracts
        $this->assertSame([], ContractService::remindersDue($c, 100.0, '2026-12-11', 30, 80));                    // ended: expired by the check instead
    }

    public function testNetUnitPrice(): void
    {
        $this->assertSame('95000.000000', ContractService::netUnitPrice(['quantity' => '10.000', 'unit_price' => '100000', 'discount_amount' => '50000.00'], 'quantity'));
        $this->assertSame('100000', ContractService::netUnitPrice(['cpi_quantity' => '0.000', 'unit_price' => '100000'], 'cpi_quantity'));
    }
}
