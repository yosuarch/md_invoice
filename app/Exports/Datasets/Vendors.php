<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;

/**
 * Vendors (suppliers): one row per vendor; bank details with vendors.manage only.
 */
class Vendors extends Dataset
{
    public function key(): string
    {
        return 'vendors';
    }

    public function icon(): string
    {
        return 'shop';
    }

    public function anyOf(): array
    {
        return ['vendors.view'];
    }

    public function needsViewAll(): bool
    {
        return true;
    }

    protected function table(): string
    {
        return 'vendor_list';
    }

    protected function define(): void
    {
        $sent = "FROM purchase_order x WHERE x.vendor_id = b.id AND x.deleted_at IS NULL AND x.status NOT IN ('DRAFT', 'CANCELLED')";

        $this->vendorFields(null, 'b', true);
        $this->field('note', 'b.note', 'text');
        $this->field('source_count', '(SELECT COUNT(*) FROM product_vendor pv WHERE pv.vendor_id = b.id)', 'int');
        $this->field('po_count', "(SELECT COUNT(*) {$sent})", 'int', null, ['perm' => 'costs.view']);
        $this->field('po_total', "(SELECT COALESCE(SUM(x.grand_total), 0) {$sent})", 'money', null, ['perm' => 'costs.view']);
        $this->field('last_order_date', "(SELECT MAX(x.order_date) {$sent})", 'date', null, ['perm' => 'costs.view']);
    }
}
