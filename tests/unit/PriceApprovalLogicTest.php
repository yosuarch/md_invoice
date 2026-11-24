<?php

declare(strict_types=1);

use App\Services\NotificationService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Pure parts of the below-minimum approval: who is notified (permission matrix).
 *
 * @internal
 */
final class PriceApprovalLogicTest extends CIUnitTestCase
{
    public function testGrantsHandlesExactAndWildcardPermissions(): void
    {
        $this->assertTrue(NotificationService::grants(['prices.override'], 'prices.override'));
        $this->assertTrue(NotificationService::grants(['prices.*'], 'prices.override'));
        $this->assertFalse(NotificationService::grants(['proposals.*'], 'prices.override'));
        $this->assertFalse(NotificationService::grants([], 'prices.override'));
    }

    public function testOnlyManagementAndAppAdminApprovePrices(): void
    {
        $groups = NotificationService::groupsWith('prices.override', config('AuthGroups')->matrix);
        sort($groups);

        $this->assertSame(['app_admin', 'management'], $groups);
    }
}
