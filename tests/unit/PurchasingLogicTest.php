<?php

declare(strict_types=1);

use App\Services\Margin;
use App\Services\PurchaseOrderService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Pure purchasing logic: order margin (ordered cost + estimate for the rest) and the PO status after receipts.
 *
 * @internal
 */
final class PurchasingLogicTest extends CIUnitTestCase
{
    public function testMarginWithOrderedAndEstimatedCost(): void
    {
        $m = Margin::compute([
            ['title' => 'semen', 'quantity' => '10.000', 'sale_total' => '800000.00', 'ordered_qty' => '6.000', 'ordered_cost' => '360000.00', 'estimate_unit_cost' => '62000.000000'],
            ['title' => 'jasa', 'quantity' => '1.000', 'sale_total' => '200000.00', 'ordered_qty' => '0', 'ordered_cost' => '0', 'estimate_unit_cost' => null],
        ]);

        // 360.000 ordered + 4 × 62.000 estimated = 608.000; the service line has no cost
        $this->assertSame('608000.00', $m['lines'][0]['cost_total']);
        $this->assertTrue($m['lines'][0]['estimated']);
        $this->assertTrue($m['lines'][1]['missing']);
        $this->assertSame('1000000.00', $m['sale_total']);
        $this->assertSame('392000.00', $m['margin']);
        $this->assertSame('39.2', $m['percent']);
        $this->assertSame(1, $m['unknown']);
        $this->assertFalse($m['loss']);
    }

    public function testMarginFlagsALoss(): void
    {
        $m = Margin::compute([['title' => 'besi', 'quantity' => '2', 'sale_total' => '100000.00', 'ordered_qty' => '2', 'ordered_cost' => '120000.00', 'estimate_unit_cost' => null]]);

        $this->assertTrue($m['loss']);
        $this->assertSame('-20000.00', $m['margin']);
    }

    public function testReceivedStatus(): void
    {
        $this->assertSame('SENT', PurchaseOrderService::receivedStatus([['quantity' => '5', 'received_qty' => '0']]));
        $this->assertSame('PARTIALLY_RECEIVED', PurchaseOrderService::receivedStatus([['quantity' => '5', 'received_qty' => '5'], ['quantity' => '2', 'received_qty' => '0']]));
        $this->assertSame('RECEIVED', PurchaseOrderService::receivedStatus([['quantity' => '5', 'received_qty' => '5'], ['quantity' => '2', 'received_qty' => '2.000']]));
    }
}
