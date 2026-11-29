<?php

declare(strict_types=1);

use App\Services\DeliveryService;
use App\Services\PurchaseOrderService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Vendor split on the delivery note: posted splits, validation, PO grouping, proposal line mapping, linked receipt.
 *
 * @internal
 */
final class DeliverySplitTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        helper('format');
    }

    public function testLegacyQuantityBecomesOneOwnStockSplit(): void
    {
        $this->assertSame([['quantity' => '5', 'source' => 'stock', 'ship' => 'CUSTOMER']], DeliveryService::normalizeSplits(['quantity' => ' 5 ']));
        $this->assertSame([], DeliveryService::normalizeSplits(['quantity' => '']));
        $this->assertSame([], DeliveryService::normalizeSplits(['quantity' => '0']));
    }

    public function testSplitsDropEmptyRowsAndDefaultShipToSchool(): void
    {
        $splits = DeliveryService::normalizeSplits(['splits' => [
            ['quantity' => '60', 'source' => 'stock'],
            ['quantity' => '', 'source' => '4'],
            ['quantity' => '40', 'source' => '4', 'ship' => 'STORE'],
            ['quantity' => '2', 'source' => '5', 'ship' => 'whatever'],
            'not a row',
        ]]);

        $this->assertSame([
            ['quantity' => '60', 'source' => 'stock', 'ship' => 'CUSTOMER'],
            ['quantity' => '40', 'source' => '4', 'ship' => 'STORE'],
            ['quantity' => '2', 'source' => '5', 'ship' => 'CUSTOMER'],
        ], $splits);
    }

    public function testSplitErrors(): void
    {
        $vendors = [4 => 'TOKO A'];
        $ok      = [['quantity' => '60', 'source' => 'stock', 'ship' => 'CUSTOMER'], ['quantity' => '40', 'source' => '4', 'ship' => 'CUSTOMER']];

        $this->assertNull(DeliveryService::splitErrors($ok, '100', 'BAG', true, $vendors));
        $this->assertNotNull(DeliveryService::splitErrors($ok, '99.5', 'BAG', true, $vendors), 'total above the remaining quantity');
        $this->assertNotNull(DeliveryService::splitErrors($ok, '100', 'BAG', false, $vendors), 'vendor split without purchasing rights');
        $this->assertNotNull(DeliveryService::splitErrors([['quantity' => '1', 'source' => '9', 'ship' => 'CUSTOMER']], '5', 'BAG', true, $vendors), 'unknown vendor');
        $this->assertNotNull(DeliveryService::splitErrors([['quantity' => 'abc', 'source' => 'stock', 'ship' => 'CUSTOMER']], '5', 'BAG', true, $vendors));
        $this->assertNull(DeliveryService::splitErrors([['quantity' => '5', 'source' => 'stock', 'ship' => 'CUSTOMER']], '5', 'BAG', false, []), 'own stock needs no rights');
    }

    public function testVendorSplitsAreGroupedPerVendorAndDelivery(): void
    {
        $rows = [
            ['source' => 'stock', 'ship' => 'CUSTOMER', 'quantity' => '60', 'delivery_note_item_id' => 1],
            ['source' => '4', 'ship' => 'CUSTOMER', 'quantity' => '40', 'delivery_note_item_id' => 1],
            ['source' => '4', 'ship' => 'CUSTOMER', 'quantity' => '3', 'delivery_note_item_id' => 2],
            ['source' => '4', 'ship' => 'STORE', 'quantity' => '1', 'delivery_note_item_id' => 2],
            ['source' => '5', 'ship' => 'STORE', 'quantity' => '10', 'delivery_note_item_id' => 3],
        ];
        $groups = DeliveryService::groupSplits($rows);

        $this->assertSame(['4:CUSTOMER', '4:STORE', '5:STORE'], array_keys($groups));
        $this->assertCount(2, $groups['4:CUSTOMER']);
        $this->assertSame([], DeliveryService::groupSplits([$rows[0]]));
    }

    public function testInvoiceLinesMapToTheirProposalLinesInOrder(): void
    {
        $proposal = [
            ['id' => 10, 'product_id' => 1, 'variant_id' => null],
            ['id' => 11, 'product_id' => 2, 'variant_id' => 7],
            ['id' => 12, 'product_id' => 1, 'variant_id' => null],
        ];
        $invoice = [
            ['id' => 20, 'product_id' => 1, 'variant_id' => null],
            ['id' => 21, 'product_id' => 2, 'variant_id' => 7],
            ['id' => 22, 'product_id' => 1, 'variant_id' => null],
            ['id' => 23, 'product_id' => 3, 'variant_id' => null],
        ];

        $this->assertSame([20 => 10, 21 => 11, 22 => 12], PurchaseOrderService::mapProposalItems($invoice, $proposal));
    }

    public function testLinkedTakeReceivesWhatIsOpenOnLinkedLines(): void
    {
        $lines = [
            ['id' => 1, 'delivery_note_item_id' => 5, 'open' => '40.000'],
            ['id' => 2, 'delivery_note_item_id' => null, 'open' => '3.000'],
            ['id' => 3, 'delivery_note_item_id' => 6, 'open' => '0.000'],
        ];

        $this->assertSame([1 => '40.000'], PurchaseOrderService::linkedTake($lines));
    }
}
