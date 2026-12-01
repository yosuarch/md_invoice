<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;

/**
 * Purchase orders (internal cost data): one row per PO.
 */
class PurchaseOrders extends Dataset
{
    public function key(): string
    {
        return 'purchase_orders';
    }

    public function icon(): string
    {
        return 'cart-check';
    }

    public function anyOf(): array
    {
        return ['purchases.view'];
    }

    public function allOf(): array
    {
        return ['costs.view'];
    }

    public function needsViewAll(): bool
    {
        return true;
    }

    protected function table(): string
    {
        return 'purchase_order';
    }

    public function dateField(): ?string
    {
        return 'order_date';
    }

    protected function define(): void
    {
        $this->rel('vendor', 'vendor_list v ON v.id = b.vendor_id');
        $this->purchaseOrderFields(null, 'b', true);
        $this->field('received_lines', '(SELECT COUNT(DISTINCT gi.purchase_order_item_id) FROM goods_receipt_item gi JOIN goods_receipt g ON g.id = gi.goods_receipt_id WHERE g.purchase_order_id = b.id AND g.deleted_at IS NULL)', 'int');
        $this->field('last_receipt_date', '(SELECT MAX(g.received_on) FROM goods_receipt g WHERE g.purchase_order_id = b.id AND g.deleted_at IS NULL)', 'date', null, ['filter' => true]);
        $this->vendorFields('vendor', 'v');
        $this->markDefault('vendor.vendor_name');
    }
}
