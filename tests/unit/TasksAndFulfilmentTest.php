<?php

declare(strict_types=1);

use App\Services\ActivityService;
use App\Services\NotificationService;
use App\Services\PurchaseOrderService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Fulfilment per order line (source order, draft grouping, dropship allocation) and task assignment rules.
 *
 * @internal
 */
final class TasksAndFulfilmentTest extends CIUnitTestCase
{
    public function testAllocateSpreadsDeliveredQuantityOverOpenLines(): void
    {
        $lines = [
            ['id' => 1, 'product_id' => 7, 'variant_id' => null, 'open' => '4.000'],
            ['id' => 2, 'product_id' => 7, 'variant_id' => null, 'open' => '10.000'],
            ['id' => 3, 'product_id' => 8, 'variant_id' => 2, 'open' => '5.000'],
            ['id' => 4, 'product_id' => 9, 'variant_id' => null, 'open' => '0.000'],
        ];
        $take = PurchaseOrderService::allocate(['7:0' => '6', '8:2' => '20', '9:0' => '3'], $lines);

        $this->assertSame([1 => '4.000', 2 => '2.000', 3 => '5.000'], $take); // over-delivery capped, closed line skipped
    }

    public function testAllocateNothingDelivered(): void
    {
        $this->assertSame([], PurchaseOrderService::allocate([], [['id' => 1, 'product_id' => 1, 'variant_id' => null, 'open' => '1']]));
    }

    public function testDraftsAreGroupedByVendorAndDelivery(): void
    {
        $this->assertSame('5:STORE', PurchaseOrderService::groupKey(5, 'STORE'));
        $this->assertSame('5:CUSTOMER', PurchaseOrderService::groupKey(5, 'CUSTOMER'));
        $this->assertSame('5:STORE', PurchaseOrderService::groupKey(5, 'anything'));
    }

    public function testSourcesPreferredThenValidByCostThenExpired(): void
    {
        $sorted = PurchaseOrderService::sortSources([
            ['vendor_id' => 1, 'cost_price' => '90', 'is_preferred' => 0, 'expired' => false, 'variant_key' => 0],
            ['vendor_id' => 2, 'cost_price' => '80', 'is_preferred' => 0, 'expired' => true, 'variant_key' => 0],
            ['vendor_id' => 3, 'cost_price' => '95', 'is_preferred' => 1, 'expired' => false, 'variant_key' => 0],
            ['vendor_id' => 4, 'cost_price' => '85', 'is_preferred' => 0, 'expired' => false, 'variant_key' => 0],
            ['vendor_id' => 4, 'cost_price' => '70', 'is_preferred' => 0, 'expired' => false, 'variant_key' => 12], // variant source wins
        ]);

        $this->assertSame([3, 4, 1, 2], array_map(static fn (array $s): int => $s['vendor_id'], $sorted));
        $this->assertSame('70', $sorted[1]['cost_price']);
    }

    public function testAssigneeRules(): void
    {
        $this->assertTrue(ActivityService::assigneeAllowed(null, 5, false));
        $this->assertTrue(ActivityService::assigneeAllowed(5, 5, false));
        $this->assertFalse(ActivityService::assigneeAllowed(6, 5, false));
        $this->assertTrue(ActivityService::assigneeAllowed(6, 5, true));
        $this->assertTrue(ActivityService::assigneeAllowed(6, 5, false, 6)); // keeps the assignee a manager chose
        $this->assertFalse(ActivityService::assigneeAllowed(7, 5, false, 6));
    }

    public function testOnlyManagementAndAppAdminAssignTasks(): void
    {
        $groups = NotificationService::groupsWith('tasks.assign', config('AuthGroups')->matrix);
        sort($groups);

        $this->assertSame(['app_admin', 'management'], $groups);
    }
}
